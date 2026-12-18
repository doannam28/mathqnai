<?php

namespace Tests\Unit;

use App\Services\QuestionImportService;
use PHPUnit\Framework\TestCase;

class QuestionImportServiceTest extends TestCase
{
    public function test_splits_questions_when_heading_is_on_its_own_line(): void
    {
        $service = new QuestionImportService();

        $blocks = $service->splitLinesIntoQuestionBlocks([
            'Câu 1.',
            'Nội dung câu 1',
            'A. Đáp án A',
            'B. Đáp án B',
            'Câu 2.',
            'Nội dung câu 2',
            'Câu 12.',
            'Nội dung câu 12',
        ]);

        $this->assertCount(3, $blocks);
        $this->assertSame(['Nội dung câu 1', 'A. Đáp án A', 'B. Đáp án B'], $blocks[0]['lines']);
        $this->assertSame(['Nội dung câu 2'], $blocks[1]['lines']);
        $this->assertSame(['Nội dung câu 12'], $blocks[2]['lines']);
    }

    public function test_keeps_content_on_the_same_line_as_heading(): void
    {
        $service = new QuestionImportService();

        $blocks = $service->splitLinesIntoQuestionBlocks([
            'Câu 1. Nội dung liền sau tiêu đề',
            'A. 1',
            'Câu 2. Câu tiếp theo',
        ]);

        $this->assertCount(2, $blocks);
        $this->assertSame(['Nội dung liền sau tiêu đề', 'A. 1'], $blocks[0]['lines']);
        $this->assertSame(['Câu tiếp theo'], $blocks[1]['lines']);
    }
}
