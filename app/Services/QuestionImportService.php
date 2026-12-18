<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class QuestionImportService
{
    protected const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    protected const NS_M = 'http://schemas.openxmlformats.org/officeDocument/2006/math';
    protected const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    protected const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    /**
     * @return list<array{lines: list<string>}>
     */
    public function extractQuestionBlocksFromDocx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Không thể đọc file DOCX.');
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
            if ($xml === false) {
                throw new \RuntimeException('Không tìm thấy nội dung trong file DOCX.');
            }

            $rels = $this->parseDocumentRels((string) $zip->getFromName('word/_rels/document.xml.rels'));
            $imageDir = 'questions/import/' . date('YmdHis') . '_' . Str::random(6);

            $previous = libxml_use_internal_errors(true);
            $dom = new \DOMDocument();
            $dom->loadXML($xml);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('w', self::NS_W);
            $xpath->registerNamespace('m', self::NS_M);

            $lines = [];
            foreach ($xpath->query('/w:document/w:body/*') as $child) {
                if (!$child instanceof \DOMElement) {
                    continue;
                }

                if ($child->localName === 'p') {
                    foreach ($this->paragraphToLines($child, $zip, $rels, $imageDir) as $line) {
                        $lines[] = $line;
                    }
                    continue;
                }

                if ($child->localName === 'tbl') {
                    foreach ($this->tableToLines($child, $zip, $rels, $imageDir) as $line) {
                        $lines[] = $line;
                    }
                }
            }

            return $this->splitLinesIntoQuestionBlocks($lines);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<array{lines: list<string>}>
     */
    public function extractQuestionBlocksFromPdf(string $path): array
    {
        $text = $this->extractPdfText($path);
        $lines = preg_split('/\R/u', $text) ?: [];

        return $this->splitLinesIntoQuestionBlocks($lines);
    }

    /**
     * @param list<string> $lines
     * @return list<array{lines: list<string>}>
     */
    public function splitLinesIntoQuestionBlocks(array $lines): array
    {
        $blocks = [];
        $currentBlock = null;

        foreach ($lines as $line) {
            $line = $this->normalizeImportLine((string) $line);
            if ($this->isBlankImportLine($line)) {
                continue;
            }

            $heading = $this->matchQuestionHeading($line);
            if ($heading !== null) {
                $this->flushQuestionBlock($blocks, $currentBlock);

                $currentBlock = ['lines' => []];
                if (!$this->isBlankImportLine($heading['rest'])) {
                    $currentBlock['lines'][] = $heading['rest'];
                }
                continue;
            }

            if ($currentBlock === null) {
                continue;
            }

            $currentBlock['lines'][] = $line;
        }

        $this->flushQuestionBlock($blocks, $currentBlock);

        return $blocks;
    }

    /**
     * @param list<string> $lines
     */
    public function renderQuestionBlockHtml(array $lines): string
    {
        $html = '';
        foreach ($this->trimQuestionLines($lines) as $line) {
            $lineHtml = $this->lineToHtml($line);
            if ($this->isBlankRenderedHtml($lineHtml)) {
                continue;
            }

            $html .= '<p>' . $lineHtml . '</p>';
        }

        return $html;
    }

    /**
     * @param array<string, string> $rels
     * @return list<string>
     */
    protected function paragraphToLines(\DOMElement $paragraph, \ZipArchive $zip, array $rels, string $imageDir): array
    {
        $text = $this->convertContainer($paragraph, $zip, $rels, $imageDir);
        $parts = preg_split('/\R/u', $text) ?: [];
        $lines = [];
        foreach ($parts as $part) {
            $part = $this->normalizeImportLine($part);
            if (!$this->isBlankImportLine($part)) {
                $lines[] = $part;
            }
        }

        return $lines;
    }

    /**
     * @param array<string, string> $rels
     * @return list<string>
     */
    protected function tableToLines(\DOMElement $table, \ZipArchive $zip, array $rels, string $imageDir): array
    {
        $lines = [];
        foreach ($table->getElementsByTagNameNS(self::NS_W, 'tr') as $row) {
            if (!$row instanceof \DOMElement) {
                continue;
            }

            foreach ($row->childNodes as $cell) {
                if (!$cell instanceof \DOMElement || $cell->localName !== 'tc') {
                    continue;
                }

                $cellLines = [];
                foreach ($cell->childNodes as $child) {
                    if (!$child instanceof \DOMElement) {
                        continue;
                    }
                    if ($child->localName === 'p') {
                        foreach ($this->paragraphToLines($child, $zip, $rels, $imageDir) as $line) {
                            $cellLines[] = $line;
                        }
                    } elseif ($child->localName === 'tbl') {
                        foreach ($this->tableToLines($child, $zip, $rels, $imageDir) as $line) {
                            $cellLines[] = $line;
                        }
                    }
                }

                $cellText = $this->normalizeImportLine(implode(' ', $cellLines));
                if (!$this->isBlankImportLine($cellText)) {
                    $lines[] = $cellText;
                }
            }
        }

        return $lines;
    }

    /**
     * @param array<string, string> $rels
     */
    protected function convertContainer(\DOMNode $node, \ZipArchive $zip, array $rels, string $imageDir): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $out .= $this->convertElement($child, $zip, $rels, $imageDir);
            }
        }

        return $out;
    }

    /**
     * @param array<string, string> $rels
     */
    protected function convertElement(\DOMElement $element, \ZipArchive $zip, array $rels, string $imageDir): string
    {
        $name = $element->localName;

        if (in_array($name, ['pPr', 'rPr', 'sectPr', 'tblPr', 'tblGrid', 'trPr', 'tcPr', 'bookmarkStart', 'bookmarkEnd'], true)) {
            return '';
        }

        if ($name === 'oMath' || $name === 'oMathPara') {
            $latex = trim($this->ommlToLatex($element));
            return $latex === '' ? '' : '\\(' . $latex . '\\)';
        }

        if ($name === 't') {
            return (string) $element->textContent;
        }

        if ($name === 'tab') {
            return "\t";
        }

        if ($name === 'br' || $name === 'cr') {
            return "\n";
        }

        if ($name === 'drawing' || $name === 'pict' || $name === 'object') {
            return $this->extractImagePlaceholder($element, $zip, $rels, $imageDir);
        }

        if ($name === 'AlternateContent') {
            foreach ($element->childNodes as $child) {
                if ($child instanceof \DOMElement && in_array($child->localName, ['Choice', 'Fallback'], true)) {
                    $converted = $this->convertContainer($child, $zip, $rels, $imageDir);
                    if (trim($converted) !== '') {
                        return $converted;
                    }
                }
            }

            return '';
        }

        return $this->convertContainer($element, $zip, $rels, $imageDir);
    }

    protected function ommlToLatex(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $this->latexFromMathText($node->textContent);
        }

        if (!$node instanceof \DOMElement) {
            return '';
        }

        $name = $node->localName;
        if (str_ends_with($name, 'Pr') || $name === 'ctrlPr') {
            return '';
        }

        return match ($name) {
            't' => $this->latexFromMathText((string) $node->textContent),
            'f' => $this->ommlFractionToLatex($node),
            'rad' => $this->ommlRadicalToLatex($node),
            'sSup' => $this->ommlScriptToLatex($node, 'e', 'sup', '^{'),
            'sSub' => $this->ommlScriptToLatex($node, 'e', 'sub', '_{'),
            'sSubSup' => '{' . $this->ommlFirstChildLatex($node, 'e') . '}_{' . $this->ommlFirstChildLatex($node, 'sub') . '}^{' . $this->ommlFirstChildLatex($node, 'sup') . '}',
            'sPre' => '{}^{' . $this->ommlFirstChildLatex($node, 'sup') . '}_{' . $this->ommlFirstChildLatex($node, 'sub') . '}{' . $this->ommlFirstChildLatex($node, 'e') . '}',
            'd' => $this->ommlDelimiterToLatex($node),
            'm' => $this->ommlMatrixToLatex($node),
            'mr' => $this->ommlMatrixRowToLatex($node),
            'func' => $this->ommlFuncToLatex($node),
            'nary' => $this->ommlNaryToLatex($node),
            'eqArr' => $this->ommlEqArrToLatex($node),
            'bar' => '\\overline{' . $this->ommlFirstChildLatex($node, 'e') . '}',
            'acc' => $this->ommlChildrenLatex($node),
            'groupChr' => $this->ommlChildrenLatex($node),
            'limLow' => '\\underset{' . $this->ommlFirstChildLatex($node, 'lim') . '}{' . $this->ommlFirstChildLatex($node, 'e') . '}',
            'limUpp' => '\\overset{' . $this->ommlFirstChildLatex($node, 'lim') . '}{' . $this->ommlFirstChildLatex($node, 'e') . '}',
            'box', 'borderBox', 'phant', 'e', 'num', 'den', 'deg', 'sub', 'sup', 'fName', 'lim', 'oMath', 'oMathPara', 'r' => $this->ommlChildrenLatex($node),
            default => $this->ommlChildrenLatex($node),
        };
    }

    protected function ommlChildrenLatex(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= $this->ommlToLatex($child);
        }

        return $out;
    }

    protected function ommlFirstChildLatex(\DOMElement $node, string $localName): string
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === $localName) {
                return $this->ommlToLatex($child);
            }
        }

        return '';
    }

    protected function ommlFractionToLatex(\DOMElement $node): string
    {
        return '\\frac{' . $this->ommlFirstChildLatex($node, 'num') . '}{' . $this->ommlFirstChildLatex($node, 'den') . '}';
    }

    protected function ommlRadicalToLatex(\DOMElement $node): string
    {
        $deg = trim($this->ommlFirstChildLatex($node, 'deg'));
        $inner = $this->ommlFirstChildLatex($node, 'e');
        if ($deg !== '') {
            return '\\sqrt[' . $deg . ']{' . $inner . '}';
        }

        return '\\sqrt{' . $inner . '}';
    }

    protected function ommlScriptToLatex(\DOMElement $node, string $baseName, string $scriptName, string $open): string
    {
        return '{' . $this->ommlFirstChildLatex($node, $baseName) . '}' . $open . $this->ommlFirstChildLatex($node, $scriptName) . '}';
    }

    protected function ommlDelimiterToLatex(\DOMElement $node): string
    {
        $beg = $this->ommlPropertyValue($node, 'dPr', 'begChr');
        $end = $this->ommlPropertyValue($node, 'dPr', 'endChr');
        $inner = $this->ommlChildrenLatex($node);

        if ($beg === '{' && ($end === '' || $end === null)) {
            return '\\begin{cases}' . $inner . '\\end{cases}';
        }

        $left = $this->latexDelimiter($beg ?? '(');
        $right = $this->latexDelimiter($end ?? ')');

        return '\\left' . $left . $inner . '\\right' . $right;
    }

    protected function ommlMatrixToLatex(\DOMElement $node): string
    {
        $rows = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === 'mr') {
                $rows[] = $this->ommlMatrixRowToLatex($child);
            }
        }

        return implode(' \\\\ ', $rows);
    }

    protected function ommlMatrixRowToLatex(\DOMElement $node): string
    {
        $cells = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === 'e') {
                $cells[] = $this->ommlToLatex($child);
            }
        }

        return implode(' & ', $cells);
    }

    protected function ommlFuncToLatex(\DOMElement $node): string
    {
        $name = trim($this->ommlFirstChildLatex($node, 'fName'));
        $arg = $this->ommlFirstChildLatex($node, 'e');
        $known = ['sin', 'cos', 'tan', 'cot', 'log', 'ln', 'max', 'min', 'gcd', 'deg', 'exp', 'sec', 'csc', 'sinh', 'cosh', 'tanh'];
        if (in_array($name, $known, true)) {
            return '\\' . $name . ' ' . $arg;
        }

        return $name . $arg;
    }

    protected function ommlNaryToLatex(\DOMElement $node): string
    {
        $char = $this->ommlPropertyValue($node, 'naryPr', 'chr') ?? '∑';
        $op = match ($char) {
            '∑', 'Σ' => '\\sum',
            '∏' => '\\prod',
            '∫' => '\\int',
            default => $this->latexFromMathText($char),
        };

        return $op . '_{' . $this->ommlFirstChildLatex($node, 'sub') . '}^{' . $this->ommlFirstChildLatex($node, 'sup') . '}{' . $this->ommlFirstChildLatex($node, 'e') . '}';
    }

    protected function ommlEqArrToLatex(\DOMElement $node): string
    {
        $rows = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->localName === 'e') {
                $rows[] = $this->ommlToLatex($child);
            }
        }

        return '\\begin{aligned}' . implode(' \\\\ ', $rows) . '\\end{aligned}';
    }

    protected function ommlPropertyValue(\DOMElement $node, string $prName, string $childName): ?string
    {
        foreach ($node->childNodes as $child) {
            if (!$child instanceof \DOMElement || $child->localName !== $prName) {
                continue;
            }

            foreach ($child->childNodes as $prop) {
                if (!$prop instanceof \DOMElement || $prop->localName !== $childName) {
                    continue;
                }

                return $this->ommlVal($prop);
            }
        }

        return null;
    }

    protected function ommlVal(\DOMElement $element): string
    {
        if ($element->hasAttributeNS(self::NS_M, 'val')) {
            return $element->getAttributeNS(self::NS_M, 'val');
        }
        if ($element->hasAttribute('m:val')) {
            return $element->getAttribute('m:val');
        }
        if ($element->hasAttribute('val')) {
            return $element->getAttribute('val');
        }

        return '';
    }

    protected function latexDelimiter(?string $char): string
    {
        $char = (string) $char;
        return match ($char) {
            '' => '.',
            '{' => '\\{',
            '}' => '\\}',
            default => $char,
        };
    }

    protected function latexFromMathText(string $text): string
    {
        $text = strtr($text, [
            '≥' => '\\ge ',
            '≤' => '\\le ',
            '≠' => '\\ne ',
            '±' => '\\pm ',
            '·' => '\\cdot ',
            '×' => '\\times ',
            '÷' => '\\div ',
            'π' => '\\pi ',
            '∞' => '\\infty ',
            '√' => '\\sqrt',
            '−' => '-',
            '–' => '-',
            '°' => '^{\\circ}',
            'α' => '\\alpha ',
            'β' => '\\beta ',
            'γ' => '\\gamma ',
            'θ' => '\\theta ',
            'Δ' => '\\Delta ',
            '∈' => '\\in ',
            '∉' => '\\notin ',
            '→' => '\\to ',
            '≈' => '\\approx ',
            '≡' => '\\equiv ',
            '∠' => '\\angle ',
            '△' => '\\triangle ',
            '⊥' => '\\perp ',
            '∥' => '\\parallel ',
            '…' => '\\ldots ',
        ]);

        return preg_replace('/(?<!\\\\)\b(sin|cos|tan|cot|sec|csc|log|ln)\b/u', '\\\\$1 ', $text) ?? $text;
    }

    /**
     * @param array<string, string> $rels
     */
    protected function extractImagePlaceholder(\DOMElement $element, \ZipArchive $zip, array $rels, string $imageDir): string
    {
        $embedId = $this->findBlipEmbedId($element);
        if ($embedId === null || !isset($rels[$embedId])) {
            return '';
        }

        $zipPath = $this->resolveZipPath($rels[$embedId]);
        $binary = $zip->getFromName($zipPath);
        if ($binary === false || $binary === '') {
            return '';
        }

        $extension = strtolower(pathinfo($zipPath, PATHINFO_EXTENSION) ?: 'png');
        if (!in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'], true)) {
            $extension = 'png';
        }

        $filename = Str::random(12) . '.' . $extension;
        $relative = trim($imageDir, '/') . '/' . $filename;
        Storage::disk('admin')->put($relative, $binary);

        return '[[[IMG:/uploads/' . $relative . ']]]';
    }

    protected function findBlipEmbedId(\DOMElement $element): ?string
    {
        $blips = $element->getElementsByTagNameNS(self::NS_A, 'blip');
        foreach ($blips as $blip) {
            if (!$blip instanceof \DOMElement) {
                continue;
            }
            if ($blip->hasAttributeNS(self::NS_R, 'embed')) {
                return $blip->getAttributeNS(self::NS_R, 'embed');
            }
            if ($blip->hasAttribute('r:embed')) {
                return $blip->getAttribute('r:embed');
            }
            if ($blip->hasAttribute('embed')) {
                return $blip->getAttribute('embed');
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function parseDocumentRels(string $xml): array
    {
        if ($xml === '') {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $rels = [];
        foreach ($dom->getElementsByTagName('Relationship') as $rel) {
            if (!$rel instanceof \DOMElement) {
                continue;
            }
            $id = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            if ($id !== '' && $target !== '') {
                $rels[$id] = $target;
            }
        }

        return $rels;
    }

    protected function resolveZipPath(string $target): string
    {
        $target = str_replace('\\', '/', $target);
        if (str_starts_with($target, '/')) {
            return ltrim($target, '/');
        }

        $parts = [];
        foreach (explode('/', 'word/' . $target) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return implode('/', $parts);
    }

    /**
     * @param list<array{lines: list<string>}> $blocks
     * @param array{lines: list<string>}|null $currentBlock
     */
    protected function flushQuestionBlock(array &$blocks, ?array &$currentBlock): void
    {
        if ($currentBlock === null) {
            return;
        }

        $lines = $this->trimQuestionLines($currentBlock['lines'] ?? []);
        if ($lines !== []) {
            $blocks[] = ['lines' => $lines];
        }

        $currentBlock = null;
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    protected function trimQuestionLines(array $lines): array
    {
        $filtered = [];
        foreach ($lines as $line) {
            $line = $this->normalizeImportLine((string) $line);
            if ($this->isBlankImportLine($line)) {
                continue;
            }
            $filtered[] = $line;
        }

        return $filtered;
    }

    /**
     * @return array{number:int, rest:string}|null
     */
    protected function matchQuestionHeading(string $text): ?array
    {
        $text = $this->normalizeImportLine($text);
        if (preg_match('/^(?:Câu|Cau)\s*(\d+)\s*[:.\)\-\x{FF1A}]?\s*(.*)$/iu', $text, $matches)) {
            return [
                'number' => (int) $matches[1],
                'rest' => $this->normalizeImportLine((string) ($matches[2] ?? '')),
            ];
        }

        return null;
    }

    protected function normalizeImportLine(string $text): string
    {
        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        } else {
            $text = str_replace(["a\u{0302}", "A\u{0302}"], ['â', 'Â'], $text);
        }

        $text = str_replace(["\r\n", "\r", "\n"], ' ', $text);
        $text = preg_replace('/[\x{00AD}\x{180E}\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;
        $text = preg_replace('/\p{Cf}/u', '', $text) ?? $text;
        $text = preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $text) ?? $text;
        $text = preg_replace('/[\t\f\v\p{Z}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ {2,}/u', ' ', $text) ?? $text;

        return trim($text);
    }

    protected function isBlankImportLine(string $text): bool
    {
        return $this->normalizeImportLine($text) === '';
    }

    protected function isBlankRenderedHtml(string $html): bool
    {
        if (stripos($html, '<img') !== false) {
            return false;
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return $this->isBlankImportLine($text);
    }

    protected function lineToHtml(string $line): string
    {
        $parts = preg_split('/(\[\[\[IMG:.*?\]\]\])/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $html = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^\[\[\[IMG:(.+?)\]\]\]$/', $part, $matches)) {
                $src = htmlspecialchars((string) $matches[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $html .= '<img src="' . $src . '" alt="" style="max-width:100%;height:auto;">';
                continue;
            }

            $html .= $this->lineToMathHtml($part);
        }

        return $html;
    }

    protected function lineToMathHtml(string $line): string
    {
        $line = str_replace(['−', '–'], '-', $line);
        $parts = preg_split('/(\\\\\(.+?\\\\\)|\\\\\[.+?\\\\\])/su', $line, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $html = '';

        foreach ($parts as $part) {
            $part = (string) $part;
            if ($part === '') {
                continue;
            }

            if (preg_match('/^\\\\\(.+\\\\\)|\\\\\[.+\\\\\]$/su', $part)) {
                $html .= $part;
                continue;
            }

            $html .= $this->tokenizePlainMath($part);
        }

        return $html;
    }

    protected function tokenizePlainMath(string $line): string
    {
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

    protected function extractPdfText(string $path): string
    {
        $binary = @file_get_contents($path);
        if (!is_string($binary) || $binary === '') {
            return '';
        }

        $lines = [];
        if (preg_match_all('/BT\s*(.*?)\s*ET/s', $binary, $blocks)) {
            foreach ($blocks[1] as $block) {
                $line = '';
                if (preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/', (string) $block, $strings)) {
                    foreach ($strings[0] as $string) {
                        $line .= stripcslashes(substr((string) $string, 1, -1));
                    }
                }
                $line = $this->normalizeImportLine($line);
                if (!$this->isBlankImportLine($line)) {
                    $lines[] = $line;
                }
            }
        }

        return implode("\n", $lines);
    }
}
