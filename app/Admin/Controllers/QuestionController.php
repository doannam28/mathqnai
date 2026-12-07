<?php

namespace App\Admin\Controllers;

use App\Helpers\Utility;
use App\Models\Category;
use App\Models\Question;
use App\Models\TaxonomyItem;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Encore\Admin\Admin;
class QuestionController extends BaseAdminController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'Question';
    protected $ajax = true;

    protected function getQuestionTypeLabel($type): string
    {
        return match ((int) $type) {
            1 => 'Nhiều đáp án',
            2 => 'Đúng/Sai',
            default => 'Một đáp án',
        };
    }

    protected function normalizeResultValues($result): array
    {
        if (is_array($result)) {
            return array_values(array_filter(array_map('trim', $result), static fn ($value) => $value !== ''));
        }

        $result = trim((string) $result);
        if ($result === '') {
            return [];
        }

        $decoded = json_decode($result, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return array_values(array_filter(array_map('trim', $decoded), static fn ($value) => $value !== ''));
        }

        return array_values(array_filter(array_map('trim', explode(',', $result)), static fn ($value) => $value !== ''));
    }

    protected function buildAnswerOptionHtml(string $name, array $options, array $selectedValues, string $type = 'radio'): string
    {
        $html = '<div class="row g-2">';
        foreach ($options as $value => $label) {
            $id = $name . '_' . preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $value);
            $checked = in_array((string) $value, $selectedValues, true) ? ' checked' : '';
            $inputName = $type === 'checkbox' ? $name . '[]' : $name;
            $inputType = $type === 'checkbox' ? 'checkbox' : 'radio';
            $html .= '<div class="col-md-6"><label class="question-answer-option">';
            $html .= '<input type="' . $inputType . '" name="' . e($inputName) . '" value="' . e((string) $value) . '" id="' . e($id) . '"' . $checked . '>';
            $html .= '<span>' . e($label) . '</span>';
            $html .= '</label></div>';
        }
        $html .= '</div>';

        return $html;
    }

    protected function buildAnswerEditorHtml(int $type, array $selectedValues): string
    {
        $singleOptions = [
            'A' => 'A',
            'B' => 'B',
            'C' => 'C',
            'D' => 'D',
        ];
        $trueFalseOptions = [
            'Đúng' => 'Đúng',
            'Sai' => 'Sai',
        ];

        $selectedSingle = [$selectedValues[0] ?? ''];
        $selectedMulti = $selectedValues;
        $selectedTrueFalse = [$selectedValues[0] ?? ''];

        return '
            <div class="question-answer-editor mt-3">
                <div class="question-answer-block" data-type="0">
                    <div class="fw-semibold mb-2">Đáp án một lựa chọn</div>
                    ' . $this->buildAnswerOptionHtml('result_single', $singleOptions, $selectedSingle, 'radio') . '
                </div>
                <div class="question-answer-block mt-3" data-type="1">
                    <div class="fw-semibold mb-2">Đáp án nhiều lựa chọn</div>
                    <div class="text-muted small mb-2">Có thể chọn nhiều phương án cùng lúc.</div>
                    ' . $this->buildAnswerOptionHtml('result_multi', $singleOptions, $selectedMulti, 'checkbox') . '
                </div>
                <div class="question-answer-block mt-3" data-type="2">
                    <div class="fw-semibold mb-2">Đáp án đúng / sai</div>
                    ' . $this->buildAnswerOptionHtml('result_tf', $trueFalseOptions, $selectedTrueFalse, 'radio') . '
                </div>
            </div>
        ';
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        // Render công thức toán học bằng MathJax
        Admin::script(<<<'JS'

    function renderMathJaxGrid() {
        if (!window.MathJax || !window.MathJax.typesetPromise) {
            return;
        }

        const elements = document.querySelectorAll('.mathjax-content');

        if (!elements.length) {
            return;
        }

        MathJax.typesetClear(Array.from(elements));

        MathJax.typesetPromise(Array.from(elements))
            .catch(function (error) {
                console.error('MathJax error:', error);
            });
    }

    // Render lần đầu
    $(function () {
        renderMathJaxGrid();
    });

    // Render lại khi PJAX tải dữ liệu mới
    $(document)
        .off('pjax:end.mathjax')
        .on('pjax:end.mathjax', function () {
            renderMathJaxGrid();
        });

    JS);


        \Admin::css('/assets/css/admin-question.css');
        $grid = new Grid(new Question());
        $grid->tools(function ($tools) {
            $importUrl = url(config('admin.route.prefix') . '/questions/import');
            $tools->append('<a href="' . e($importUrl) . '" class="btn btn-sm btn-success"><i class="fa fa-upload"></i> Import file</a>');
        });
        // Sắp xếp mặc định theo ID giảm dần
        $grid->model()->orderBy('id', 'desc');
        //filter
        $grid->filter(function ($filter) {
            $filter->disableIdFilter();
            $filter->equal('level', __('Level'))->select([0 => 'Dễ', 1 => 'Trung bình', 2 => 'Khó']);
            $filter->equal('cat_id', __('Danh mục toán'))->select( \App\Models\TaxonomyItem::where('taxonomy_id', 1)
                ->pluck('name', 'id'));
        });

        $grid->column('id', __('Id'));
        $grid->column('title', __('Tiêu đề'));
        $grid->column('cat_id', __('Danh mục toán'))->display(function(){
            $cat = TaxonomyItem::where('id',$this->cat_id)->first();
            return isset($cat->name)?$cat->name:'';
        });
        $questionTypeLabels = [
            0 => 'Một đáp án',
            1 => 'Nhiều đáp án',
            2 => 'Đúng/Sai',
        ];
        $grid->column('type', __('Kiểu câu hỏi'))->display(function () use ($questionTypeLabels) {
            return $questionTypeLabels[(int) ($this->type ?? 0)] ?? 'Một đáp án';
        });
        $grid->column('level', __('Level'))->display(function(){
            if($this->level == 1) return "Trung Bình";
            if($this->level == 2) return "Khó";
            return "Dễ";
        });
        $grid->column('hocky', __('Học kỳ'))->display(function () {
            return match ((int) ($this->hocky ?? 0)) {
                1 => 'Học kỳ I',
                2 => 'Học kỳ II',
                default => 'Không học kỳ',
            };
        });
        $grid->column('content', __('Câu hỏi'))
            ->display(function ($content) {
                return '
            <div class="question-content mathjax-content">
                '.$content.'
            </div>
        ';
            });
        $grid->column('result', __('Câu trả lời'));
        $grid->column('order', __('Order'))->editable()->sortable();
        $grid->column('status', __('Trạng thái'))->switch();


        $grid->column('created_at', __('Ngày tạo'))->display(function ($created_at) {
            return date('d/m/Y H:i', strtotime($created_at));
        });
        $grid->column('updated_at', __('Ngày cập nhật'))->display(function ($updated_at) {
            return date('d/m/Y H:i', strtotime($updated_at));
        });
        $grid->actions(function ($actions) {
            $actions->disableView();
        });
        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     */
    protected function detail($id): \Illuminate\Foundation\Application|Redirector|RedirectResponse|Application
    {
        return redirect("/admin/questions/$id/edit");
    }

    public function downloadDocxTemplate()
    {
        $path = Storage::disk('admin')->path('question-imports/source/teamplate_mau_file_docx.docx');
        if (!is_file($path)) {
            abort(404);
        }

        return response()->streamDownload(function () use ($path) {
            readfile($path);
        }, 'teamplate_mau_file_docx.docx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ]);
    }

    public function import(Content $content)
    {
        $message = session('question_import_message');
        $error = session('question_import_error');

        $catOptions = \App\Models\TaxonomyItem::query()
            ->where('taxonomy_id', 1)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        $html = '<div class="box box-primary">';
        $html .= '<div class="box-header with-border"><h3 class="box-title">Import câu hỏi từ file</h3></div>';
        $html .= '<div class="box-body">';
        $html .= '<p class="text-muted">Hỗ trợ <strong>.pdf</strong> và <strong>.docx</strong>.</p>';
        $html .= '<p class="text-muted">Trong form này, danh mục toán, kiểu câu hỏi, level và result đều không bắt buộc. Nếu bỏ trống, hệ thống sẽ tự gán mặc định để giáo viên sửa sau.</p>';

        if (!empty($message)) {
            $html .= '<div class="alert alert-success d-flex align-items-center justify-content-between gap-3">';
            $html .= '<div>' . e($message) . '</div>';
            $html .= '<a href="' . e(url(config('admin.route.prefix') . '/questions')) . '" class="btn btn-sm btn-primary">Quay về danh sách câu hỏi</a>';
            $html .= '</div>';
        }

        if (!empty($error)) {
            $html .= '<div class="alert alert-danger">' . e($error) . '</div>';
        }

        $html .= '<form method="POST" action="' . e(url(config('admin.route.prefix') . '/questions/import')) . '" enctype="multipart/form-data">';
        $html .= csrf_field();
        $html .= '<div class="row">';
        $html .= '<div class="col-md-6">';
        $html .= '<div class="form-group">';
        $html .= '<label>File đề thi</label>';
        $html .= '<input type="file" name="file" class="form-control" accept=".pdf,.docx,.pdf" required>';
        $html .= '<div style="margin-top:8px;">';
        $html .= '<a target="_blank" href="/uploads/question-imports/source/teamplate_mau_file_docx.docx" data-pjax="0" class="btn btn-sm btn-info"><i class="fa fa-file-word-o"></i> File docx mẫu</a>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div class="col-md-6">';
        $html .= '<div class="form-group">';
        $html .= '<label>Danh mục toán</label>';
        $html .= '<select name="cat_id" class="form-control">';
        $html .= '<option value="">-- Không chọn --</option>';
        foreach ($catOptions as $id => $name) {
            $selected = (string) old('cat_id') === (string) $id ? ' selected' : '';
            $html .= '<option value="' . e((string) $id) . '"' . $selected . '>' . e($name) . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="row">';
        $html .= '<div class="col-md-6">';
        $html .= '<div class="form-group">';
        $html .= '<label>Kiểu câu hỏi</label>';
        $html .= '<select name="type" class="form-control">';
        $html .= '<option value="">-- Không chọn --</option>';
        $questionTypes = [
            0 => 'Một đáp án (A, B, C, D)',
            1 => 'Nhiều đáp án (A, B, C, D)',
            2 => 'Đúng / Sai',
        ];
        foreach ($questionTypes as $value => $label) {
            $selected = (string) old('type') === (string) $value ? ' selected' : '';
            $html .= '<option value="' . e((string) $value) . '"' . $selected . '>' . e($label) . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '<div class="col-md-6">';
        $html .= '<div class="form-group">';
        $html .= '<label>Level</label>';
        $html .= '<select name="level" class="form-control">';
        $html .= '<option value="">-- Không chọn --</option>';
        $levels = [
            0 => 'Dễ',
            1 => 'Trung bình',
            2 => 'Khó',
        ];
        foreach ($levels as $value => $label) {
            $selected = (string) old('level') === (string) $value ? ' selected' : '';
            $html .= '<option value="' . e((string) $value) . '"' . $selected . '>' . e($label) . '</option>';
        }
        $html .= '</select>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</div>';

        $html .= '<div class="alert alert-info">';
        $html .= '<strong>Lưu ý:</strong>  </br> - Ưu tiên file docx và các câu theo kiểu "Câu 1", "Câu 2" rồi xuống dòng mới đến nội dung câu hỏi. </br> - Giữa các câu cần 1 dòng trống để tách biệt.  </br> - Nếu công thức toán học quá phức tạp hệ thống có thể không chuyển đúng thì hãy sửa lại riêng câu đó dùng ảnh hoặc sửa trong "∑ Công thức toán" của trình soạn thảo.';
        $html .= '</div>';

        $html .= '<div class="form-group">';
        $html .= '<button type="submit" class="btn btn-primary"><i class="fa fa-upload"></i> Import</button> ';
        $html .= '<a href="' . e(url(config('admin.route.prefix') . '/questions')) . '" class="btn btn-default">Quay lại</a>';
        $html .= '</div>';
        $html .= '</form>';
        $html .= '</div></div>';

        return $content
            ->title('Import câu hỏi')
            ->description('Upload file và tách câu tự động')
            ->body($html);
    }

    public function importStore()
    {
        $file = Request::file('file');
        if (!$file) {
            return redirect(url(config('admin.route.prefix') . '/questions/import'))
                ->withInput(Request::except('file'))
                ->with('question_import_error', 'Bạn chưa chọn file để import.');
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, ['pdf', 'docx'], true)) {
            return redirect(url(config('admin.route.prefix') . '/questions/import'))
                ->withInput(Request::except('file'))
                ->with('question_import_error', 'Chỉ hỗ trợ file PDF hoặc DOCX.');
        }

        $sourcePath = Storage::disk('admin')->putFileAs(
            'question-imports/source',
            $file,
            Str::random(16) . '.' . $extension
        );

        $fullPath = Storage::disk('admin')->path($sourcePath);
        if ($extension === 'pdf') {
            $blocks = $this->extractQuestionBlocksFromPdfText($fullPath);
        } else {
            $blocks = $this->extractQuestionBlocksFromDocx($fullPath);
        }

        if (empty($blocks)) {
            return redirect(url(config('admin.route.prefix') . '/questions/import'))
                ->withInput(Request::except('file'))
                ->with('question_import_error', 'Không đọc được nội dung câu hỏi từ file. Hãy kiểm tra cấu trúc file.');
        }

        $catId = Request::input('cat_id');
        $type = Request::input('type');
        $level = Request::input('level');

        $catId = $catId === null || $catId === '' ? null : (int) $catId;
        $type = $type === null || $type === '' ? 0 : (int) $type;
        $level = $level === null || $level === '' ? 0 : (int) $level;

        $nextOrder = (int) (Question::query()->max('order') ?? 0);
        $createdCount = 0;

        foreach ($blocks as $index => $block) {
            $question = new Question();
            $question->title = 'Câu ' . ($index + 1);
            $question->order = $nextOrder + $index + 1;
            $question->level = $level;
            $question->cat_id = $catId;
            $question->type = $type;
            $question->content = $this->renderQuestionBlockHtml($block['lines'] ?? []);
            $question->result = null;
            $question->status = 1;
            $question->save();
            $createdCount++;
        }

        return redirect(url(config('admin.route.prefix') . '/questions/import'))
            ->with('question_import_message', 'Đã import thành công ' . $createdCount . ' câu hỏi.');
    }

    protected function extractQuestionBlocksFromDocx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Không thể đọc file DOCX.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false) {
            throw new \RuntimeException('Không tìm thấy nội dung trong file DOCX.');
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = [];
        foreach ($xpath->query('//w:body/w:p') as $paragraph) {
            $parts = [];
            foreach ($xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph) as $node) {
                if ($node->nodeName === 'w:t') {
                    $parts[] = $node->textContent;
                } elseif ($node->nodeName === 'w:tab') {
                    $parts[] = "\t";
                } else {
                    $parts[] = "\n";
                }
            }

            $paragraphs[] = trim(implode('', $parts));
        }

        $blocks = [];
        $currentBlock = null;
        foreach ($paragraphs as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }

            if ($this->isQuestionHeadingText($line)) {
                if ($currentBlock !== null && !empty($currentBlock['lines'])) {
                    $blocks[] = $currentBlock;
                }

                $currentBlock = [
                    'lines' => [],
                ];
                continue;
            }

            if ($currentBlock === null) {
                continue;
            }

            $currentBlock['lines'][] = $line;
        }

        if ($currentBlock !== null && !empty($currentBlock['lines'])) {
            $blocks[] = $currentBlock;
        }

        return $blocks;
    }

    protected function isQuestionHeadingText(string $text): bool
    {
        return (bool) preg_match('/^(?:Câu|Cau)\s*\d+\s*[:.\)-]?\s*$/iu', trim($text));
    }

    protected function stripQuestionHeadingText(string $text): string
    {
        if (preg_match('/^(?:Câu|Cau)\s*\d+\s*[:.\)-]?\s*(.*)$/iu', trim($text), $matches)) {
            return trim((string) ($matches[1] ?? ''));
        }

        return trim($text);
    }

    protected function renderQuestionBlockHtml(array $lines): string
    {
        $lines = array_values(array_filter(array_map(static fn ($line) => trim((string) $line), $lines), static fn ($line) => $line !== ''));
        if (empty($lines)) {
            return '';
        }

        $html = '';
        foreach ($lines as $line) {
            $html .= '<p>' . $this->lineToMathHtml($line) . '</p>';
        }

        return $html;
    }

    protected function lineToMathHtml(string $line): string
    {
        $line = str_replace(['−', '–'], '-', $line);
        $pattern = '/(√\s*(?:\([^\)]+\)|[A-Za-z0-9]+)|[A-Za-z0-9\)\]]+[²³]|-?\d+\s*\/\s*-?\d+|π|×|÷)/u';
        $parts = preg_split($pattern, $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $html = '';

        foreach ($parts as $part) {
            $part = (string) $part;
            if ($part === '') {
                continue;
            }

            if ($this->isMathToken($part)) {
                $html .= '\\(' . $this->mathTokenToLatex($part) . '\\)';
                continue;
            }

            $html .= $this->escapeHtmlPreservingSpaces($part);
        }

        return $html;
    }

    protected function escapeHtmlPreservingSpaces(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return preg_replace_callback('/ {2,}/', static function ($matches) {
            return str_repeat('&nbsp;', strlen($matches[0]));
        }, $escaped) ?? $escaped;
    }

    protected function isMathToken(string $part): bool
    {
        return (bool) preg_match('/^√\s*(?:\([^\)]+\)|[A-Za-z0-9]+)$|^[A-Za-z0-9\)\]]+[²³]$|^-?\d+\s*\/\s*-?\d+$|^π$|^×$|^÷$/u', $part);
    }

    protected function mathTokenToLatex(string $part): string
    {
        $part = trim($part);

        if (preg_match('/^√\s*(?:\(([^)]+)\)|([A-Za-z0-9]+))$/u', $part, $matches)) {
            $content = $matches[1] !== '' ? $matches[1] : ($matches[2] ?? '');
            return '\\sqrt{' . $this->escapeLatex($content) . '}';
        }

        if (preg_match('/^([A-Za-z0-9\)\]]+)([²³])$/u', $part, $matches)) {
            $base = $matches[1] ?? '';
            $sup = ($matches[2] ?? '') === '²' ? '2' : '3';
            return $this->escapeLatex($base) . '^{' . $sup . '}';
        }

        if (preg_match('/^(-?\d+)\s*\/\s*(-?\d+)$/u', $part, $matches)) {
            return '\\frac{' . $this->escapeLatex($matches[1] ?? '') . '}{' . $this->escapeLatex($matches[2] ?? '') . '}';
        }

        return match ($part) {
            'π' => '\\pi',
            '×' => '\\times',
            '÷' => '\\div',
            default => $this->escapeLatex($part),
        };
    }

    protected function escapeLatex(string $text): string
    {
        return strtr($text, [
            '\\' => '\\textbackslash{}',
            '{' => '\\{',
            '}' => '\\}',
            '$' => '\\$',
            '&' => '\\&',
            '#' => '\\#',
            '%' => '\\%',
            '_' => '\\_',
            '^' => '\\^{}',
            '~' => '\\~{}',
        ]);
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {


        $form = new Form(new Question());
        $form->setTitle($this->title);
        $form->tools(function ($tools) {
            $tools->disableView();
            $tools->disableDelete();
        });
        //hide footer
        $form->footer(function ($footer) {
            $footer->disableViewCheck();
            $footer->disableEditingCheck();
            $footer->disableCreatingCheck();
        });
        $form->text('title', __('Tiêu đề'))->required();
        $mang = ["0"=>"Dễ","1"=>"Trung bình","2"=>"Khó"];
        $form->select('level', 'Level')
            ->options($mang)
            ->required();
        $form->select('hocky', 'Học kỳ')
            ->options([
                0 => 'Không học kỳ',
                1 => 'Học kỳ I',
                2 => 'Học kỳ II',
            ])
            ->default(0)
            ->required();
        $typeOptions = [
            0 => 'Một đáp án (A, B, C, D)',
            1 => 'Nhiều đáp án (A, B, C, D)',
            2 => 'Đúng / Sai',
        ];
        $editingQuestionId = (int) Request::segment(3);
        $editingQuestion = $editingQuestionId > 0 ? Question::find($editingQuestionId) : null;
        $form->select('type', 'Kiểu câu hỏi')
            ->options($typeOptions)
            ->default(0)
            ->required();
        $form->select('cat_id', 'Danh mục toán')
            ->options(
                \App\Models\TaxonomyItem::where('taxonomy_id', 1)
                    ->pluck('name', 'id')
            )
            ->required();
        $form->tinyEditor('content', __('Câu hỏi'));
        $selectedResultValues = $this->normalizeResultValues($editingQuestion->result ?? '');
        $form->hidden('result')->attribute('id', 'question_result');
        $form->html($this->buildAnswerEditorHtml((int) ($editingQuestion->type ?? 0), $selectedResultValues));
        $form->number('order', __('Vị trí'))->default(0);
        $form->switch('status', __('Trạng thái'))->default(1);
        $form->saving(function (\Encore\Admin\Form $form) {
            $request = Request::all();
            if(!isset($request["_edit_inline"]) && !empty($form->title)) {
                $type = (int) ($request['type'] ?? $form->type ?? 0);
                $result = '';

                if ($type === 1) {
                    $multi = $request['result_multi'] ?? [];
                    $multi = is_array($multi) ? array_values(array_filter(array_map('trim', $multi), static fn ($value) => $value !== '')) : [];
                    $result = implode(',', $multi);
                } elseif ($type === 2) {
                    $result = trim((string) ($request['result_tf'] ?? ''));
                } else {
                    $result = trim((string) ($request['result_single'] ?? ''));
                }

                if ($result === '') {
                    throw new \RuntimeException('Vui lòng chọn câu trả lời cho câu hỏi.');
                }

                $form->result = $result;
                if(!isset($request["_edit_inline"]) && !empty($form->title)) {
                    if(!empty($form->content)){
                        $content = $form->content;
                        $content = str_replace("../../../uploads","/uploads", $content);
                        $content = str_replace("../../uploads","/uploads", $content);
                        $form->content = str_replace("../uploads","/uploads", $content);
                    }
                }
            }

        });

        \Admin::script(<<<'JS'
$(function () {
    var typeSelect = $('select[name="type"]');
    var hiddenResult = $('#question_result');
    var blocks = $('.question-answer-block');

    function syncResultValue() {
        var type = parseInt(typeSelect.val() || '0', 10);
        blocks.hide();
        blocks.filter('[data-type="' + type + '"]').show();

        var value = '';
        if (type === 1) {
            var values = [];
            $('input[name="result_multi[]"]:checked').each(function () {
                values.push($(this).val());
            });
            value = values.join(',');
        } else if (type === 2) {
            value = $('input[name="result_tf"]:checked').val() || '';
        } else {
            value = $('input[name="result_single"]:checked').val() || '';
        }

        hiddenResult.val(value);
    }

    $(document).on('change', 'input[name="result_single"], input[name="result_multi[]"], input[name="result_tf"], select[name="type"]', syncResultValue);

    typeSelect.on('change', syncResultValue);
    syncResultValue();
});
JS);
        return $form;
    }
}
