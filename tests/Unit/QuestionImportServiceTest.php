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

    public function test_splits_questions_even_with_many_blank_lines_between_them(): void
    {
        $service = new QuestionImportService();

        $blocks = $service->splitLinesIntoQuestionBlocks([
            'Câu 1.',
            'Nội dung câu 1',
            '',
            '   ',
            "\u{00A0}",
            "\u{200B}",
            "\t",
            '',
            '',
            '',
            'Câu 2.',
            '',
            " \u{00A0} ",
            'Nội dung câu 2',
            '',
            'A. Đáp án A',
            '',
        ]);

        $this->assertCount(2, $blocks);
        $this->assertSame(['Nội dung câu 1'], $blocks[0]['lines']);
        $this->assertSame(['Nội dung câu 2', 'A. Đáp án A'], $blocks[1]['lines']);
    }

    public function test_detects_heading_with_invisible_prefix_after_blank_lines(): void
    {
        $service = new QuestionImportService();

        $blocks = $service->splitLinesIntoQuestionBlocks([
            'Câu 1.',
            'Nội dung câu 1',
            '',
            '',
            "\u{200B}Câu 2.",
            'Nội dung câu 2',
        ]);

        $this->assertCount(2, $blocks);
        $this->assertSame(['Nội dung câu 1'], $blocks[0]['lines']);
        $this->assertSame(['Nội dung câu 2'], $blocks[1]['lines']);
    }

    public function test_render_skips_blank_lines_inside_a_question(): void
    {
        $service = new QuestionImportService();

        $html = $service->renderQuestionBlockHtml([
            'Nội dung câu 1',
            '',
            '   ',
            "\u{00A0}",
            "\u{200B}",
            'A. Đáp án A',
            '',
        ]);

        $this->assertSame('<p>Nội dung câu 1</p><p>A. Đáp án A</p>', $html);
    }
}
