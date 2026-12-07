<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamResultExplanation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ExamExplanationService
{
    public function __construct(
        protected GeminiService $geminiService
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function generateAndStore(ExamAttempt $attempt, array $items): void
    {
        $items = array_values(array_filter($items, static fn ($item) => is_array($item) && !empty($item['question_id']) && !empty($item['exam_result_id'])));
        if (empty($items)) {
            return;
        }

        $modelName = (string) config('services.gemini.model', 'gemini-3.8-flash');
        $cachedItems = [];
        $pendingItems = [];

        foreach ($items as $item) {
            $questionId = (int) ($item['question_id'] ?? 0);
            $resultId = (int) ($item['exam_result_id'] ?? 0);
            $studentAnswer = (string) ($item['student_answer'] ?? '');
            if ($questionId <= 0 || $resultId <= 0) {
                continue;
            }
            if ($this->shouldSkipStudentAnswer($studentAnswer)) {
                continue;
            }

            $cached = $this->findCachedExplanation($questionId, $studentAnswer);
            $cachedExplanation = $cached !== null
                ? $this->geminiService->normalizeExplanationText((string) ($cached['explanation'] ?? ''))
                : '';
            if ($cached !== null && $cachedExplanation !== '') {
                $cachedItems[] = [
                    'item' => $item,
                    'explanation' => $cachedExplanation,
                    'model' => (string) ($cached['model'] ?? 'cache'),
                ];
                continue;
            }

            $pendingItems[] = $item;
        }

        foreach ($cachedItems as $cachedItem) {
            $item = $cachedItem['item'];
            $questionId = (int) ($item['question_id'] ?? 0);
            $resultId = (int) ($item['exam_result_id'] ?? 0);
            if ($questionId <= 0 || $resultId <= 0) {
                continue;
            }

            ExamResultExplanation::updateOrCreate(
                ['exam_result_id' => $resultId],
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $questionId,
                    'user_id' => (int) $attempt->user_id,
                    'explanation' => $cachedItem['explanation'],
                    'model' => $cachedItem['model'] !== '' ? $cachedItem['model'] : $modelName,
                ]
            );
        }

        if (empty($pendingItems)) {
            return;
        }

        $explanations = $this->geminiService->generateBatchExplanations($pendingItems);
        if (empty($explanations)) {
            return;
        }

        foreach ($pendingItems as $item) {
            $questionId = (int) ($item['question_id'] ?? 0);
            $resultId = (int) ($item['exam_result_id'] ?? 0);
            if ($questionId <= 0 || $resultId <= 0) {
                continue;
            }

            $explanation = $this->geminiService->normalizeExplanationText((string) ($explanations[$questionId] ?? ''));
            if ($explanation === '') {
                continue;
            }

            ExamResultExplanation::updateOrCreate(
                ['exam_result_id' => $resultId],
                [
                    'attempt_id' => $attempt->id,
                    'question_id' => $questionId,
                    'user_id' => (int) $attempt->user_id,
                    'explanation' => $explanation,
                    'model' => $modelName,
                ]
            );
        }
    }

    /**
     * @param Collection<int, \stdClass> $results
     * @param array<int, array<string, mixed>> $questionMetaById
     * @return array<int, array<string, mixed>>
     */
    public function buildItemsFromResults(Collection $results, array $questionMetaById): array
    {
        $items = [];

        foreach ($results as $row) {
            if ((bool) ($row->is_correct ?? false)) {
                continue;
            }

            $questionId = (int) ($row->question_id ?? 0);
            if ($questionId <= 0) {
                continue;
            }

            $studentAnswer = trim((string) ($row->answer ?? ''));
            if ($this->shouldSkipStudentAnswer($studentAnswer)) {
                continue;
            }

            $questionMeta = $questionMetaById[$questionId] ?? [];
            $items[] = [
                'question_id' => $questionId,
                'exam_result_id' => (int) ($row->id ?? 0),
                'subject' => (string) ($questionMeta['subject'] ?? 'Toán'),
                'question' => (string) ($questionMeta['question'] ?? ''),
                'image_paths' => (array) ($questionMeta['image_paths'] ?? []),
                'correct_answer' => (string) ($row->correct_answer ?? ''),
                'student_answer' => $studentAnswer,
            ];
        }

        return $items;
    }

    protected function findCachedExplanation(int $questionId, string $studentAnswer): ?array
    {
        $normalizedStudentAnswer = $this->normalizeAnswerForCache($studentAnswer);
        if ($normalizedStudentAnswer === '') {
            return null;
        }

        $rows = DB::table('exam_result_explanations as ex')
            ->join('exam_results as er', 'ex.exam_result_id', '=', 'er.id')
            ->where('er.question_id', $questionId)
            ->orderByDesc('ex.id')
            ->limit(100)
            ->get([
                'er.answer as student_answer',
                'ex.explanation',
                'ex.model',
            ]);

        foreach ($rows as $row) {
            $cachedAnswer = $this->normalizeAnswerForCache((string) ($row->student_answer ?? ''));
            if ($cachedAnswer !== $normalizedStudentAnswer) {
                continue;
            }

            return [
                'explanation' => trim((string) ($row->explanation ?? '')),
                'model' => (string) ($row->model ?? 'cache'),
            ];
        }

        return null;
    }

    protected function shouldSkipStudentAnswer(string $answer): bool
    {
        $answer = trim($answer);

        return $answer === '' || $answer === '-';
    }

    protected function normalizeAnswerForCache(string $answer): string
    {
        $answer = trim($answer);
        if ($answer === '') {
            return '';
        }

        $decoded = json_decode($answer, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $values = array_values(array_filter(array_map('trim', $decoded), static fn ($value) => $value !== ''));
            sort($values, SORT_NATURAL | SORT_FLAG_CASE);

            return implode('|', $values);
        }

        if (str_contains($answer, ',')) {
            $values = array_values(array_filter(array_map('trim', explode(',', $answer)), static fn ($value) => $value !== ''));
            sort($values, SORT_NATURAL | SORT_FLAG_CASE);

            return implode('|', $values);
        }

        return $answer;
    }
}
