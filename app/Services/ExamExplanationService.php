<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\ExamResultExplanation;
use Illuminate\Support\Collection;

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

        $explanations = $this->geminiService->generateBatchExplanations($items);
        if (empty($explanations)) {
            return;
        }

        $modelName = (string) config('services.gemini.model', 'gemini-3.8-flash');

        foreach ($items as $item) {
            $questionId = (int) ($item['question_id'] ?? 0);
            $resultId = (int) ($item['exam_result_id'] ?? 0);
            if ($questionId <= 0 || $resultId <= 0) {
                continue;
            }

            $explanation = trim((string) ($explanations[$questionId] ?? ''));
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

            $questionMeta = $questionMetaById[$questionId] ?? [];
            $items[] = [
                'question_id' => $questionId,
                'exam_result_id' => (int) ($row->id ?? 0),
                'subject' => (string) ($questionMeta['subject'] ?? 'Toán'),
                'question' => (string) ($questionMeta['question'] ?? ''),
                'image_paths' => (array) ($questionMeta['image_paths'] ?? []),
                'correct_answer' => (string) ($row->correct_answer ?? ''),
                'student_answer' => (string) ($row->answer ?? ''),
            ];
        }

        return $items;
    }
}
