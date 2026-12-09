<?php

namespace App\Services;

use App\Models\Settings;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiService
{
    public function generateBatchExplanations(array $items): array
    {
        $apiKey = (string) config('services.gemini.api_key', '');
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $results = [];
        foreach ($items as $item) {
            if (!is_array($item) || empty($item['question_id'])) {
                continue;
            }

            $questionId = (int) $item['question_id'];
            if ($questionId <= 0) {
                continue;
            }

            if ($this->shouldSkipStudentAnswer((string) ($item['student_answer'] ?? ''))) {
                continue;
            }

            $results[$questionId] = $this->generateExplanationForItem($item, $apiKey);
        }

        return $results;
    }

    protected function candidateModels(): array
    {
        $models = array_filter([
            (string) config('services.gemini.model', 'gemini-3.5-flash-lite'),
            'gemini-3.5-flash-lite',
            'gemini-3.5-flash',
        ]);

        return array_values(array_unique($models));
    }

    protected function generateExplanationForItem(array $item, string $apiKey): string
    {
        $lastError = null;

        foreach ($this->candidateModels() as $model) {
            try {
                $result = $this->requestExplanationForItem($item, $model, $apiKey);
                if ($result !== '') {
                    return $result;
                }
            } catch (\Throwable $e) {
                $lastError = $e;
            }
        }

        if ($lastError !== null) {
            report($lastError);
        }

        return $this->buildFallbackExplanation($item);
    }

    protected function requestExplanationForItem(array $item, string $model, string $apiKey): string
    {
        $prompt = $this->buildPrompt($item);
        $parts = [
            [
                'text' => $prompt,
            ],
        ];

        foreach ($this->extractImagePaths($item) as $imagePath) {
            $imagePart = $this->buildImagePart($imagePath);
            if ($imagePart !== null) {
                $parts[] = $imagePart;
            }
        }

        $response = Http::timeout(60)
            ->acceptJson()
            ->asJson()
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . urlencode($apiKey), [
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => $parts,
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.2,
                    'maxOutputTokens' => 600,
                ],
            ]);
        //dd($response->status(), $response->body());
        if (!$response->successful()) {
            throw new RuntimeException('Gemini API error: ' . $response->body());
        }

        $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
        return $this->normalizeExplanationText($this->parseExplanationPayload($text));
    }

    protected function buildPrompt(array $item): string
    {
        $payload = [
            'question_id' => (int) ($item['question_id'] ?? 0),
            'subject' => (string) ($item['subject'] ?? 'Toán'),
            'question' => (string) ($item['question'] ?? ''),
            'correct_answer' => (string) ($item['correct_answer'] ?? ''),
            'student_answer' => (string) ($item['student_answer'] ?? ''),
            'has_image' => !empty($this->extractImagePaths($item)),
        ];

        $jsonInput = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $customPrompt = trim((string) (Settings::first()?->promt ?? ''));
        if ($customPrompt !== '') {
            return $this->buildPromptFromTemplate($customPrompt, $jsonInput);
        }

        return $this->buildDefaultPrompt($jsonInput);
    }

    protected function buildPromptFromTemplate(string $template, string $jsonInput): string
    {
        return trim($template) . "\n\n" . $this->promptSuffix($jsonInput);
    }

    protected function buildDefaultPrompt(string $jsonInput): string
    {
        return $this->promptBody() . "\n\n" . $this->promptSuffix($jsonInput);
    }

    protected function promptBody(): string
    {
        return <<<'PROMPT'
Bạn là giáo viên Toán THCS. Hãy giải thích ngắn, dễ hiểu cho học sinh lớp 6-9.

Yêu cầu:
- Chỉ trả về JSON thuần, không markdown, không giải thích ngoài JSON.
- Output là một object JSON có 2 khóa: question_id và explanation.
- explanation tối đa 2-4 câu, ngắn gọn, thân thiện, dễ hiểu.
- Luôn bám sát đúng đề bài và đúng nguyên nhân sai của học sinh, không nói chung chung.
- Nếu học sinh làm sai thì phải nêu rõ: đáp án đúng là gì, học sinh sai ở đâu, và vì sao đáp án đúng mới đúng.
- Không được tự ý suy đoán lỗi như "điều kiện xác định", "rút gọn căn thức", "nhầm dấu" nếu đề bài không thật sự có nội dung đó.
- Nếu câu hỏi là ảnh, hãy đọc nội dung trong ảnh thật kỹ rồi giải thích đúng theo chính câu hỏi đó, không suy diễn ngoài ảnh.
- Với câu trắc nghiệm, hãy nêu rõ phương án học sinh chọn và phương án đúng.
- Với bài toán hình ảnh có số liệu/ký hiệu, hãy trích đúng số liệu/ký hiệu trong ảnh trước khi giải thích.
- Không mở đầu bằng "Chào em," hay lời chào tương tự.
- Không nhắc đến AI.
- Không thêm khóa khác ngoài question_id và explanation.
PROMPT;
    }

    protected function promptSuffix(string $jsonInput): string
    {
        return <<<PROMPT
Input JSON:
{$jsonInput}

Hãy trả về đúng object JSON theo cấu trúc trên.
PROMPT;
    }

    protected function parseExplanationPayload(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $text = preg_replace('/^```(?:json)?/i', '', $text) ?? $text;
        $text = preg_replace('/```$/', '', $text) ?? $text;
        $text = trim($text);

        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            return '';
        }

        if (array_is_list($decoded)) {
            $decoded = $decoded[0] ?? [];
            if (!is_array($decoded)) {
                return '';
            }
        }

        $explanation = trim((string) ($decoded['explanation'] ?? ''));
        return $explanation;
    }

    public function normalizeExplanationText(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $text = preg_replace('/^chào em[\\s,!.:-]*/iu', '', $text) ?? $text;
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        if (!$this->looksLikeMojibake($text)) {
            return $text;
        }

        $converted = @iconv('UTF-8', 'Windows-1252//IGNORE', $text);
        if (!is_string($converted)) {
            return $text;
        }

        $converted = trim($converted);
        if ($converted === '' || !mb_check_encoding($converted, 'UTF-8')) {
            return $text;
        }

        return $converted;
    }

    protected function extractImagePaths(array $item): array
    {
        $paths = [];
        $candidates = $item['image_paths'] ?? [];
        if (!is_array($candidates)) {
            return [];
        }

        foreach ($candidates as $candidate) {
            $path = $this->normalizeLocalImagePath((string) $candidate);
            if ($path !== null && is_file($path)) {
                $paths[] = $path;
            }
        }

        return array_values(array_unique(array_slice($paths, 0, 2)));
    }

    protected function normalizeLocalImagePath(string $src): ?string
    {
        $src = trim($src);
        if ($src === '') {
            return null;
        }

        // Đã là đường dẫn tuyệt đối tới file nằm trong public/ (do HomeController trả về).
        $real = @realpath($src);
        $publicRoot = @realpath(public_path());
        if ($real !== false && $publicRoot !== false && is_file($real)
            && strpos($real, $publicRoot . DIRECTORY_SEPARATOR) === 0) {
            return $real;
        }

        $parts = parse_url($src);
        $path = $parts['path'] ?? $src;
        $path = str_replace(['..\\', '../'], '', $path);
        $path = ltrim($path, '/\\');

        if ($path === '') {
            return null;
        }

        $candidates = [
            public_path($path),
            public_path(str_replace('uploads/', 'uploads/', $path)),
            public_path(str_replace('public/', '', $path)),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function buildImagePart(string $imagePath): ?array
    {
        if (!is_file($imagePath)) {
            return null;
        }

        $mimeType = $this->guessMimeType($imagePath);
        $binary = @file_get_contents($imagePath);
        if ($binary === false || $binary === '') {
            return null;
        }

        return [
            'inline_data' => [
                'mime_type' => $mimeType,
                'data' => base64_encode($binary),
            ],
        ];
    }

    protected function guessMimeType(string $imagePath): string
    {
        $mimeType = @mime_content_type($imagePath);
        if (is_string($mimeType) && $mimeType !== '') {
            return $mimeType;
        }

        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
            default => 'application/octet-stream',
        };
    }

    protected function buildFallbackExplanation(array $item): string
    {
        $question = trim((string) ($item['question'] ?? ''));
        $correct = trim((string) ($item['correct_answer'] ?? ''));
        $student = trim((string) ($item['student_answer'] ?? ''));

        $parts = [];
        if ($question !== '') {
            $parts[] = 'Hãy xem lại kĩ đề bài và từng bước giải.';
        } else {
            $parts[] = 'Bạn cần đối chiếu lại đề và từng bước tính.';
        }
        if ($student !== '') {
            $parts[] = 'Bạn đã chọn đáp án "' . $student . '".';
        }
        if ($correct !== '') {
            $parts[] = 'Đáp án đúng là "' . $correct . '".';
        }
        $parts[] = 'Hãy so sánh từng bước làm để tìm chỗ sai và sửa lại.';

        return $this->normalizeExplanationText(implode(' ', $parts));
    }

    protected function shouldSkipStudentAnswer(string $answer): bool
    {
        $answer = trim($answer);

        return $answer === '' || $answer === '-';
    }

    protected function looksLikeMojibake(string $text): bool
    {
        return str_contains($text, 'Ã');
    }
}
