<?php

namespace App\Services\Pdf;

use Illuminate\Support\Facades\Log;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Spatie\Browsershot\Browsershot;
use Spatie\LaravelPdf\Drivers\BrowsershotDriver;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\PdfOptions;

class SmartPdfDriver extends BrowsershotDriver
{
    protected static ?bool $nodeAvailableCache = null;

    protected static ?string $resolvedNodeBinaryCache = null;

    protected static ?string $resolvedNpmBinaryCache = null;

    protected static ?string $resolvedChromeBinaryCache = null;

    public function __construct(array $config = [])
    {
        if (class_exists(Browsershot::class)) {
            parent::__construct($config);
        } else {
            $this->config = $config;
        }
    }

    public function generatePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): string
    {
        if ($this->shouldUseMpdf()) {
            return $this->generateWithMpdf($html, $headerHtml, $footerHtml, $options);
        }

        try {
            return parent::generatePdf($html, $headerHtml, $footerHtml, $options);
        } catch (\Throwable $e) {
            Log::warning('Browsershot PDF failed, falling back to mPDF: ' . $e->getMessage());

            return $this->generateWithMpdf($html, $headerHtml, $footerHtml, $options);
        }
    }

    public function savePdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options, string $path): void
    {
        if ($this->shouldUseMpdf()) {
            $this->saveWithMpdf($html, $headerHtml, $footerHtml, $options, $path);

            return;
        }

        try {
            parent::savePdf($html, $headerHtml, $footerHtml, $options, $path);
        } catch (\Throwable $e) {
            Log::warning('Browsershot PDF save failed, falling back to mPDF: ' . $e->getMessage());

            $this->saveWithMpdf($html, $headerHtml, $footerHtml, $options, $path);
        }
    }

    protected function buildBrowsershot(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): Browsershot
    {
        $html = $this->prepareHtmlForBrowsershot($html);
        if ($headerHtml !== null && trim($headerHtml) !== '') {
            $headerHtml = $this->prepareHtmlForBrowsershot($headerHtml);
        }
        if ($footerHtml !== null && trim($footerHtml) !== '') {
            $footerHtml = $this->prepareHtmlForBrowsershot($footerHtml);
        }

        $browsershot = parent::buildBrowsershot($html, $headerHtml, $footerHtml, $options);

        $this->enforcePlatformBrowsershotSettings($browsershot);

        return $browsershot;
    }

    /**
     * Override any hardcoded Windows Chrome path set inside controller ->withBrowsershot()
     * closures and apply OS-appropriate Node, npm, Chrome, node_modules, and sandbox flags.
     */
    protected function enforcePlatformBrowsershotSettings(Browsershot $browsershot): void
    {
        $nodeBinary = $this->resolveNodeBinary();
        if ($nodeBinary !== null) {
            $browsershot->setNodeBinary($nodeBinary);
        }

        $npmBinary = $this->resolveNpmBinary();
        if ($npmBinary !== null) {
            $browsershot->setNpmBinary($npmBinary);
        }

        $nodeModulesPath = $this->resolveNodeModulesPath();
        if ($nodeModulesPath !== null) {
            $browsershot->setNodeModulePath($nodeModulesPath);
        }

        $chromeBinary = $this->resolveChromeBinary();
        if ($chromeBinary !== null) {
            $browsershot->setChromePath($chromeBinary);
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            $browsershot->noSandbox();
            $browsershot->addChromiumArguments([
                'no-sandbox',
                'disable-setuid-sandbox',
                'disable-dev-shm-usage',
                'disable-gpu',
            ]);
        }
    }

    /**
     * Inline local images (including hardcoded http://localhost/Smart-School/public/images/...)
     * as base64 data URIs so Browsershot renders logos and stamps reliably on any server.
     */
    protected function prepareHtmlForBrowsershot(string $html): string
    {
        return preg_replace_callback(
            '/<img\b[^>]*>/is',
            function (array $tagMatch): string {
                $imgTag = $tagMatch[0];

                if (! preg_match('/\bsrc=(["\'])([^"\']+)\1/is', $imgTag, $srcMatch)) {
                    return $imgTag;
                }

                $quote = $srcMatch[1];
                $src = $srcMatch[2];

                if (str_starts_with($src, 'data:')) {
                    return $imgTag;
                }

                $localPath = $this->resolveLocalAssetPath($src);
                if ($localPath === null || ! @is_readable($localPath)) {
                    return $imgTag;
                }

                $fileSize = @filesize($localPath);
                if ($fileSize === false || $fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
                    return $imgTag;
                }

                $contents = @file_get_contents($localPath);
                if ($contents === false) {
                    return $imgTag;
                }

                $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
                $mime = match ($ext) {
                    'svg' => 'image/svg+xml',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    default => 'image/png',
                };

                $dataUri = 'data:' . $mime . ';base64,' . base64_encode($contents);

                $updatedTag = str_replace($srcMatch[0], 'src=' . $quote . $dataUri . $quote, $imgTag);
                $updatedTag = preg_replace('/\s+onerror=(["\']).*?\1/is', '', $updatedTag) ?? $updatedTag;

                return $updatedTag;
            },
            $html
        ) ?? $html;
    }

    protected function shouldUseMpdf(): bool
    {
        if (strtolower((string) config('laravel-pdf.driver', 'browsershot')) === 'mpdf') {
            return true;
        }

        if (strtolower((string) env('LARAVEL_PDF_DRIVER', '')) === 'mpdf') {
            return true;
        }

        if (! class_exists(Browsershot::class) || ! $this->isNodeAvailable()) {
            return true;
        }

        if ($this->resolveChromeBinary() === null) {
            return true;
        }

        return false;
    }

    protected function isNodeAvailable(): bool
    {
        if (self::$nodeAvailableCache !== null) {
            return self::$nodeAvailableCache;
        }

        return self::$nodeAvailableCache = ($this->resolveNodeBinary() !== null);
    }

    public function resolveNodeBinary(): ?string
    {
        if (self::$resolvedNodeBinaryCache !== null) {
            return self::$resolvedNodeBinaryCache !== '' ? self::$resolvedNodeBinaryCache : null;
        }

        $candidates = array_filter([
            $this->config['node_binary'] ?? null,
            env('LARAVEL_PDF_NODE_BINARY'),
        ]);

        if (PHP_OS_FAMILY !== 'Windows') {
            array_push(
                $candidates,
                '/usr/bin/node',
                '/usr/local/bin/node',
                '/opt/homebrew/bin/node'
            );

            foreach (['/home/*/.nvm/versions/node/*/bin/node', '/root/.nvm/versions/node/*/bin/node'] as $pattern) {
                $matches = @glob($pattern);
                if (is_array($matches) && $matches !== []) {
                    rsort($matches);
                    array_push($candidates, ...$matches);
                }
            }
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && @is_file($candidate)) {
                self::$resolvedNodeBinaryCache = $candidate;

                return $candidate;
            }
        }

        if (function_exists('exec')) {
            $cmd = PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node 2>/dev/null';
            $output = [];
            $exitCode = 1;
            @exec($cmd, $output, $exitCode);
            if ($exitCode === 0 && ! empty($output[0]) && @is_file(trim($output[0]))) {
                return self::$resolvedNodeBinaryCache = trim($output[0]);
            }
        }

        self::$resolvedNodeBinaryCache = '';

        return null;
    }

    public function resolveNpmBinary(): ?string
    {
        if (self::$resolvedNpmBinaryCache !== null) {
            return self::$resolvedNpmBinaryCache !== '' ? self::$resolvedNpmBinaryCache : null;
        }

        $candidates = array_filter([
            $this->config['npm_binary'] ?? null,
            env('LARAVEL_PDF_NPM_BINARY'),
        ]);

        $nodeBinary = $this->resolveNodeBinary();
        if ($nodeBinary !== null) {
            $siblingNpm = dirname($nodeBinary) . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'npm.cmd' : 'npm');
            $candidates[] = $siblingNpm;
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            array_push(
                $candidates,
                '/usr/bin/npm',
                '/usr/local/bin/npm',
                '/opt/homebrew/bin/npm'
            );
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && @is_file($candidate)) {
                self::$resolvedNpmBinaryCache = $candidate;

                return $candidate;
            }
        }

        self::$resolvedNpmBinaryCache = '';

        return null;
    }

    public function resolveChromeBinary(): ?string
    {
        if (self::$resolvedChromeBinaryCache !== null) {
            return self::$resolvedChromeBinaryCache !== '' ? self::$resolvedChromeBinaryCache : null;
        }

        $candidates = array_filter([
            $this->config['chrome_path'] ?? null,
            env('LARAVEL_PDF_CHROME_PATH'),
        ]);

        if (PHP_OS_FAMILY === 'Windows') {
            array_push(
                $candidates,
                'C:\Program Files\Google\Chrome\Application\chrome.exe',
                'C:\Program Files (x86)\Google\Chrome\Application\chrome.exe',
                'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
                'C:\Program Files\Microsoft\Edge\Application\msedge.exe'
            );
        } else {
            array_push(
                $candidates,
                '/usr/bin/google-chrome-stable',
                '/usr/bin/google-chrome',
                '/usr/bin/chromium',
                '/usr/bin/chromium-browser',
                '/snap/bin/chromium',
                '/usr/local/bin/google-chrome',
                '/usr/local/bin/chromium'
            );

            $puppeteerGlobs = [
                base_path('.cache/puppeteer/chrome/*/chrome-linux64/chrome'),
                storage_path('app/puppeteer/chrome/*/chrome-linux64/chrome'),
                '/home/*/.cache/puppeteer/chrome/*/chrome-linux64/chrome',
                '/root/.cache/puppeteer/chrome/*/chrome-linux64/chrome',
            ];

            foreach ($puppeteerGlobs as $pattern) {
                $matches = @glob($pattern);
                if (is_array($matches) && $matches !== []) {
                    rsort($matches);
                    array_push($candidates, ...$matches);
                }
            }
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && @is_file($candidate)) {
                self::$resolvedChromeBinaryCache = $candidate;

                return $candidate;
            }
        }

        if (PHP_OS_FAMILY !== 'Windows' && function_exists('exec')) {
            foreach (['google-chrome-stable', 'google-chrome', 'chromium', 'chromium-browser'] as $bin) {
                $output = [];
                $exitCode = 1;
                @exec("command -v {$bin} 2>/dev/null", $output, $exitCode);
                if ($exitCode === 0 && ! empty($output[0]) && @is_file(trim($output[0]))) {
                    return self::$resolvedChromeBinaryCache = trim($output[0]);
                }
            }
        }

        self::$resolvedChromeBinaryCache = '';

        return null;
    }

    public function resolveNodeModulesPath(): ?string
    {
        $configured = $this->config['node_modules_path'] ?? env('LARAVEL_PDF_NODE_MODULES_PATH');
        if (is_string($configured) && $configured !== '' && @is_dir($configured)) {
            return $configured;
        }

        $localModules = base_path('node_modules');
        if (@is_dir($localModules . '/puppeteer') || @is_dir($localModules . '/puppeteer-core')) {
            return $localModules;
        }

        return null;
    }

    protected function generateWithMpdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): string
    {
        $mpdf = $this->buildMpdf($html, $headerHtml, $footerHtml, $options);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    protected function saveWithMpdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options, string $path): void
    {
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $mpdf = $this->buildMpdf($html, $headerHtml, $footerHtml, $options);
        $mpdf->Output($path, Destination::FILE);
    }

    protected function buildMpdf(string $html, ?string $headerHtml, ?string $footerHtml, PdfOptions $options): Mpdf
    {
        $currentBacktrackLimit = (int) ini_get('pcre.backtrack_limit');
        if ($currentBacktrackLimit > 0 && $currentBacktrackLimit < 5000000) {
            @ini_set('pcre.backtrack_limit', '5000000');
        }

        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $isLandscape = $options->orientation === Orientation::Landscape->value;

        if ($options->paperSize && isset($options->paperSize['width'], $options->paperSize['height'])) {
            $mpdfFormat = [(float) $options->paperSize['width'], (float) $options->paperSize['height']];
        } else {
            $baseFormat = strtoupper((string) ($options->format ?: 'A4'));
            $mpdfFormat = $isLandscape ? ($baseFormat . '-L') : $baseFormat;
        }

        $margins = $options->margins ?? [];
        $marginTop = isset($margins['top']) ? (float) $margins['top'] : 10.0;
        $marginRight = isset($margins['right']) ? (float) $margins['right'] : 10.0;
        $marginBottom = isset($margins['bottom']) ? (float) $margins['bottom'] : 16.0;
        $marginLeft = isset($margins['left']) ? (float) $margins['left'] : 10.0;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $mpdfFormat,
            'orientation' => $isLandscape ? 'L' : 'P',
            'margin_top' => $marginTop,
            'margin_right' => $marginRight,
            'margin_bottom' => $marginBottom,
            'margin_left' => $marginLeft,
            'margin_header' => 4,
            'margin_footer' => 5,
            'tempDir' => $tempDir,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'default_font' => 'xbriyaz',
        ]);

        if (str_contains($html, 'dir="rtl"') || str_contains($html, "dir='rtl'") || preg_match('/\p{Arabic}/u', $html)) {
            $mpdf->SetDirectionality('rtl');
        }

        if ($headerHtml !== null && trim($headerHtml) !== '') {
            $mpdf->SetHTMLHeader($this->prepareHtmlForMpdf($headerHtml, true));
        }

        if ($footerHtml !== null && trim($footerHtml) !== '') {
            $mpdf->SetHTMLFooter($this->prepareHtmlForMpdf($footerHtml, true));
        }

        $cleanHtml = $this->prepareHtmlForMpdf($html, false);
        $this->writeHtmlInChunks($mpdf, $cleanHtml);

        return $mpdf;
    }

    /**
     * Stream large HTML documents into mPDF in DOM-balanced, self-contained chunks so
     * mPDF's pcre.backtrack_limit check and internal block tracking never fail.
     */
    protected function writeHtmlInChunks(Mpdf $mpdf, string $html): void
    {
        $backtrackLimit = (int) ini_get('pcre.backtrack_limit');
        $maxChunkBytes = $backtrackLimit > 0
            ? min(200000, max(50000, (int) floor($backtrackLimit * 0.4)))
            : 200000;

        if (strlen($html) <= $maxChunkBytes) {
            $mpdf->WriteHTML($html);

            return;
        }

        $styles = [];
        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $css = trim($match[1]);
                if ($css !== '') {
                    $styles[] = $css;
                }
            }
            $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html) ?? $html;
        }

        if ($styles !== []) {
            $mpdf->WriteHTML(implode("\n", $styles), HTMLParserMode::HEADER_CSS);
        }

        $bodyHtml = $html;
        $bodyOpen = stripos($html, '<body');
        if ($bodyOpen !== false) {
            $bodyTagEnd = strpos($html, '>', $bodyOpen);
            if ($bodyTagEnd !== false) {
                $bodyClose = strripos($html, '</body>');
                if ($bodyClose !== false && $bodyClose > $bodyTagEnd) {
                    $bodyHtml = substr($html, $bodyTagEnd + 1, $bodyClose - $bodyTagEnd - 1);
                } else {
                    $bodyHtml = substr($html, $bodyTagEnd + 1);
                }
            }
        }

        if (strlen($bodyHtml) <= $maxChunkBytes) {
            $mpdf->WriteHTML($bodyHtml, HTMLParserMode::HTML_BODY);

            return;
        }

        $chunks = $this->buildBalancedChunks($bodyHtml, $maxChunkBytes);

        foreach ($chunks as $chunk) {
            if (trim($chunk) === '') {
                continue;
            }

            $mpdf->WriteHTML($chunk, HTMLParserMode::HTML_BODY);
        }
    }

    /**
     * Group top-level HTML nodes into self-contained balanced chunks under $maxChunkBytes.
     *
     * @return array<int, string>
     */
    protected function buildBalancedChunks(
        string $html,
        int $maxChunkBytes,
        string $openPrefix = '',
        string $closeSuffix = '',
        int $recursionDepth = 0
    ): array {
        $wrapperLen = strlen($openPrefix) + strlen($closeSuffix);
        $budget = max(20000, $maxChunkBytes - $wrapperLen);
        $nodes = $this->extractTopLevelNodes($html);
        $chunks = [];
        $buffer = '';

        foreach ($nodes as $node) {
            $nodeLen = strlen($node);

            if ($buffer !== '' && (strlen($buffer) + $nodeLen) > $budget) {
                $chunks[] = $openPrefix . $buffer . $closeSuffix;
                $buffer = '';
            }

            if ($nodeLen > $budget && $recursionDepth < 8) {
                $tableChunks = $this->splitOversizedTable($node, $maxChunkBytes, $openPrefix, $closeSuffix);
                if (count($tableChunks) > 1) {
                    array_push($chunks, ...$tableChunks);
                    continue;
                }

                $unwrapped = $this->unwrapSingleElement($node);
                if ($unwrapped !== null) {
                    [$tagOpen, $innerHtml, $tagClose] = $unwrapped;
                    if ($innerHtml !== '') {
                        $nestedChunks = $this->buildBalancedChunks(
                            $innerHtml,
                            $maxChunkBytes,
                            $openPrefix . $tagOpen,
                            $tagClose . $closeSuffix,
                            $recursionDepth + 1
                        );
                        array_push($chunks, ...$nestedChunks);
                        continue;
                    }
                }

                $chunks[] = $openPrefix . $node . $closeSuffix;
                continue;
            }

            $buffer .= $node;
        }

        if ($buffer !== '') {
            $chunks[] = $openPrefix . $buffer . $closeSuffix;
        }

        return $chunks;
    }

    /**
     * Linear tag-depth scanner that splits an HTML fragment into complete top-level nodes.
     *
     * @return array<int, string>
     */
    protected function extractTopLevelNodes(string $html): array
    {
        $voidTags = [
            'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
            'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
        ];

        $nodes = [];
        $depth = 0;
        $nodeStart = 0;
        $pos = 0;
        $len = strlen($html);

        while ($pos < $len) {
            $lt = strpos($html, '<', $pos);
            if ($lt === false) {
                break;
            }

            $gt = $this->findTagEnd($html, $lt);
            if ($gt === false) {
                break;
            }

            $rawTag = trim(substr($html, $lt + 1, $gt - $lt - 1));
            if ($rawTag === '' || $rawTag[0] === '!' || $rawTag[0] === '?') {
                $pos = $gt + 1;
                continue;
            }

            if ($rawTag[0] === '/') {
                if ($depth > 0) {
                    $depth--;
                }
                if ($depth === 0) {
                    $nodes[] = substr($html, $nodeStart, ($gt + 1) - $nodeStart);
                    $nodeStart = $gt + 1;
                }
            } elseif (preg_match('/^([a-zA-Z][a-zA-Z0-9:-]*)/', $rawTag, $m)) {
                $tagName = strtolower($m[1]);
                $isSelfClosing = str_ends_with($rawTag, '/') || in_array($tagName, $voidTags, true);

                if (! $isSelfClosing) {
                    $depth++;
                } elseif ($depth === 0) {
                    $nodes[] = substr($html, $nodeStart, ($gt + 1) - $nodeStart);
                    $nodeStart = $gt + 1;
                }
            }

            $pos = $gt + 1;
        }

        if ($nodeStart < $len) {
            $tail = substr($html, $nodeStart);
            if ($tail !== '') {
                $nodes[] = $tail;
            }
        }

        return $nodes;
    }

    /**
     * Locate the closing '>' of an HTML tag starting at $lt while skipping quoted attribute values.
     */
    protected function findTagEnd(string $html, int $lt): int|false
    {
        $len = strlen($html);
        $quote = null;

        for ($i = $lt + 1; $i < $len; $i++) {
            $ch = $html[$i];
            if ($quote !== null) {
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '>') {
                return $i;
            }
        }

        return false;
    }

    /**
     * Unwrap a single container element into [$openTag, $innerHtml, $closeTag] when safe.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    protected function unwrapSingleElement(string $node): ?array
    {
        $trimmed = trim($node);
        if ($trimmed === '' || $trimmed[0] !== '<' || ! str_ends_with($trimmed, '>')) {
            return null;
        }

        $gt = $this->findTagEnd($trimmed, 0);
        if ($gt === false) {
            return null;
        }

        $rawOpen = trim(substr($trimmed, 1, $gt - 1));
        if ($rawOpen === '' || str_ends_with($rawOpen, '/') || ! preg_match('/^([a-zA-Z][a-zA-Z0-9:-]*)/', $rawOpen, $m)) {
            return null;
        }

        $tagName = strtolower($m[1]);
        $unwrappable = ['div', 'main', 'section', 'article', 'ul', 'ol', 'tbody', 'form'];
        if (! in_array($tagName, $unwrappable, true)) {
            return null;
        }

        $expectedClose = '</' . $tagName . '>';
        $closeLen = strlen($expectedClose);
        if (strlen($trimmed) <= $gt + 1 + $closeLen) {
            return null;
        }

        $actualTail = substr($trimmed, -$closeLen);
        if (strtolower($actualTail) !== $expectedClose) {
            return null;
        }

        $openTag = substr($trimmed, 0, $gt + 1);
        $innerHtml = substr($trimmed, $gt + 1, strlen($trimmed) - ($gt + 1) - $closeLen);

        return [$openTag, $innerHtml, $actualTail];
    }

    /**
     * Split an oversized <table> node across complete <tr> rows while preserving <thead>/<tfoot>.
     *
     * @return array<int, string>
     */
    protected function splitOversizedTable(
        string $tableNode,
        int $maxChunkBytes,
        string $openPrefix,
        string $closeSuffix
    ): array {
        $trimmed = trim($tableNode);
        if (! preg_match('/^<table\b/i', $trimmed) || ! preg_match('/<\/table>$/i', $trimmed)) {
            return [];
        }

        $gt = $this->findTagEnd($trimmed, 0);
        if ($gt === false) {
            return [];
        }

        $tableOpen = substr($trimmed, 0, $gt + 1);
        $tableClose = substr($trimmed, -8);
        $tableInner = substr($trimmed, $gt + 1, strlen($trimmed) - ($gt + 1) - 8);

        $thead = '';
        $tfoot = '';
        $rows = [];

        foreach ($this->extractTopLevelNodes($tableInner) as $child) {
            $childTrimmed = ltrim($child);
            if ($childTrimmed === '') {
                continue;
            }

            if (preg_match('/^<thead\b/i', $childTrimmed)) {
                $thead .= $child;
            } elseif (preg_match('/^<tfoot\b/i', $childTrimmed)) {
                $tfoot .= $child;
            } elseif (preg_match('/^<tbody\b/i', $childTrimmed)) {
                $tbodyGt = $this->findTagEnd($childTrimmed, 0);
                if ($tbodyGt !== false && preg_match('/<\/tbody>$/i', trim($childTrimmed))) {
                    $tbodyTrimmed = trim($childTrimmed);
                    $tbodyInner = substr($tbodyTrimmed, $tbodyGt + 1, strlen($tbodyTrimmed) - ($tbodyGt + 1) - 8);
                    foreach ($this->extractTopLevelNodes($tbodyInner) as $subChild) {
                        if (preg_match('/^<tr\b/i', ltrim($subChild))) {
                            $rows[] = $subChild;
                        }
                    }
                }
            } elseif (preg_match('/^<tr\b/i', $childTrimmed)) {
                $rows[] = $child;
            }
        }

        if ($rows === []) {
            return [];
        }

        $baseShellLen = strlen($openPrefix . $tableOpen . $thead . '<tbody></tbody>' . $tfoot . $tableClose . $closeSuffix);
        $rowBudget = max(20000, $maxChunkBytes - $baseShellLen);

        $rowGroups = [];
        $currentRows = '';
        foreach ($rows as $row) {
            if ($currentRows !== '' && (strlen($currentRows) + strlen($row)) > $rowBudget) {
                $rowGroups[] = $currentRows;
                $currentRows = '';
            }
            $currentRows .= $row;
        }
        if ($currentRows !== '') {
            $rowGroups[] = $currentRows;
        }

        $chunks = [];
        $lastIdx = count($rowGroups) - 1;
        foreach ($rowGroups as $idx => $groupHtml) {
            $chunks[] = $openPrefix
                . $tableOpen
                . $thead
                . '<tbody>' . $groupHtml . '</tbody>'
                . ($idx === $lastIdx ? $tfoot : '')
                . $tableClose
                . $closeSuffix;
        }

        return $chunks;
    }

    protected function prepareHtmlForMpdf(string $html, bool $isHeaderOrFooter): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/<link\b[^>]*href=["\']https?:\/\/fonts\.googleapis\.com[^"\']*["\'][^>]*>/is', '', $html) ?? $html;
        $html = preg_replace('/@import\s+url\([^)]+\)\s*;?/is', '', $html) ?? $html;
        $html = preg_replace('/<!--.*?-->/s', '', $html) ?? $html;
        $html = preg_replace('/>\s*\R\s*</', '><', $html) ?? $html;

        if ($isHeaderOrFooter) {
            $html = preg_replace('/<span\b[^>]*class=["\'][^"\']*pageNumber[^"\']*["\'][^>]*>.*?<\/span>/is', '{PAGENO}', $html) ?? $html;
            $html = preg_replace('/<span\b[^>]*class=["\'][^"\']*totalPages[^"\']*["\'][^>]*>.*?<\/span>/is', '{nbpg}', $html) ?? $html;
        }

        $html = preg_replace_callback(
            '/(<img\b[^>]*\bsrc=["\'])([^"\']+)(["\'])/is',
            function (array $matches): string {
                $prefix = $matches[1];
                $src = $matches[2];
                $suffix = $matches[3];

                if (str_starts_with($src, 'data:')) {
                    return $matches[0];
                }

                $localPath = $this->resolveLocalAssetPath($src);
                if ($localPath !== null) {
                    return $prefix . $localPath . $suffix;
                }

                return $matches[0];
            },
            $html
        ) ?? $html;

        return $html;
    }

    protected function resolveLocalAssetPath(string $src): ?string
    {
        $path = parse_url($src, PHP_URL_PATH) ?: $src;
        $path = rawurldecode($path);

        if (preg_match('#/storage/(.+)$#i', $path, $m)) {
            $candidate = storage_path('app/public/' . ltrim($m[1], '/'));
            if (@is_file($candidate)) {
                return $candidate;
            }
            $publicCandidate = public_path('storage/' . ltrim($m[1], '/'));
            if (@is_file($publicCandidate)) {
                return $publicCandidate;
            }
        }

        if (preg_match('#/images/(.+)$#i', $path, $m)) {
            $candidate = public_path('images/' . ltrim($m[1], '/'));
            if (@is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
