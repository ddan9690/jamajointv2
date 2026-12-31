<?php

namespace App\Services\Pdf;

use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;
use setasign\Fpdi\Fpdi;

class PdfDocumentAssembler
{
    public function __construct(
        protected PdfReportStorageService $storage,
    ) {
    }

    /**
     * Render a Blade view with DomPDF to a temporary PDF file on the private disk.
     * Remote URL fetching and inline PHP are disabled for security and speed.
     */
    public function renderViewToTemp(
        string $view,
        array $data,
        string $orientation = 'portrait',
        string $paper = 'a4',
    ): string {
        $normalizedOrientation = strtolower($orientation) === 'landscape' ? 'landscape' : 'portrait';

        $pdf = Pdf::loadView($view, $data)
            ->setPaper($paper, $normalizedOrientation)
            ->setOptions([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'isFontSubsettingEnabled' => true,
                'defaultFont' => 'DejaVu Sans',
                'dpi' => 96,
            ]);

        $tempPath = $this->storage->makeTempFilePath('part');
        $bytes = $pdf->output();

        if (file_put_contents($tempPath, $bytes) === false) {
            throw new RuntimeException('Failed to write temporary PDF segment.');
        }

        unset($pdf, $bytes);

        return $tempPath;
    }

    /**
     * Merge one or more PDF segments with FPDI while preserving each page's exact
     * orientation (portrait/landscape) and size, and stamp continuous "Page X of Y"
     * footers across the entire document.
     *
     * @param  array<int, string>  $partPaths
     */
    public function mergeAndNumber(
        array $partPaths,
        string $outputAbsolutePath,
        string $footerLeft = '',
    ): int {
        $validParts = array_values(array_filter(
            $partPaths,
            static fn ($p) => is_string($p) && $p !== '' && is_file($p)
        ));

        if (empty($validParts)) {
            throw new RuntimeException('No PDF segments available to assemble.');
        }

        $fpdi = new Fpdi();
        $fpdi->SetMargins(0, 0, 0);
        $fpdi->SetAutoPageBreak(false);
        $fpdi->SetCreator('JamaJoint Examination System');

        // Pass 1: count total pages accurately across all segments before stamping
        $pageSources = [];
        foreach ($validParts as $partPath) {
            $count = $fpdi->setSourceFile($partPath);
            for ($pageNo = 1; $pageNo <= $count; $pageNo++) {
                $pageSources[] = [$partPath, $pageNo];
            }
        }

        $totalPages = count($pageSources);
        if ($totalPages === 0) {
            throw new RuntimeException('Rendered PDF contained zero pages.');
        }

        // Re-instantiate cleanly for output pass with exact continuous "Page X of Y"
        unset($fpdi);
        $fpdi = new Fpdi();
        $fpdi->SetMargins(0, 0, 0);
        $fpdi->SetAutoPageBreak(false);
        $fpdi->SetCreator('JamaJoint Examination System');

        $currentSourceFile = null;
        $safeFooterLeft = $this->toLatin1($footerLeft);

        foreach ($pageSources as $index => [$partPath, $pageNo]) {
            if ($currentSourceFile !== $partPath) {
                $fpdi->setSourceFile($partPath);
                $currentSourceFile = $partPath;
            }

            $templateId = $fpdi->importPage($pageNo);
            $size = $fpdi->getTemplateSize($templateId);

            $width = (float) $size['width'];
            $height = (float) $size['height'];
            $orientation = $size['orientation'] === 'L' ? 'L' : 'P';

            $fpdi->AddPage($orientation, [$width, $height]);
            $fpdi->useTemplate($templateId, 0, 0, $width, $height);

            // Consistent footer rule & continuous page numbering across mixed orientations
            $lineY = $height - 10.5;
            $textY = $height - 8.2;
            $marginX = 8.0;

            $fpdi->SetDrawColor(210, 214, 220);
            $fpdi->SetLineWidth(0.2);
            $fpdi->Line($marginX, $lineY, $width - $marginX, $lineY);

            $fpdi->SetFont('Helvetica', '', 7.5);
            $fpdi->SetTextColor(100, 116, 139);

            if ($safeFooterLeft !== '') {
                $maxLeftWidth = max(40.0, $width - ($marginX * 2) - 42.0);
                $displayLeft = $this->truncateToWidth($fpdi, $safeFooterLeft, $maxLeftWidth);
                $fpdi->SetXY($marginX, $textY);
                $fpdi->Cell($maxLeftWidth, 4.5, $displayLeft, 0, 0, 'L');
            }

            $pageLabel = 'Page ' . ($index + 1) . ' of ' . $totalPages;
            $rightWidth = 38.0;
            $fpdi->SetXY($width - $marginX - $rightWidth, $textY);
            $fpdi->Cell($rightWidth, 4.5, $pageLabel, 0, 0, 'R');
        }

        $outputDir = dirname($outputAbsolutePath);
        if (! is_dir($outputDir) && ! mkdir($outputDir, 0755, true) && ! is_dir($outputDir)) {
            throw new RuntimeException('Could not create PDF output directory.');
        }

        $tmpOutput = $outputAbsolutePath . '.tmp';
        $fpdi->Output('F', $tmpOutput);
        unset($fpdi);

        if (! @rename($tmpOutput, $outputAbsolutePath)) {
            if (! @copy($tmpOutput, $outputAbsolutePath)) {
                @unlink($tmpOutput);
                throw new RuntimeException('Could not finalize assembled PDF file.');
            }
            @unlink($tmpOutput);
        }

        return $totalPages;
    }

    private function toLatin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);

        return is_string($converted) ? $converted : preg_replace('/[^\x20-\x7E]/', '', $text);
    }

    private function truncateToWidth(Fpdi $fpdi, string $text, float $maxWidth): string
    {
        if ($fpdi->GetStringWidth($text) <= $maxWidth) {
            return $text;
        }

        $ellipsis = '...';
        $len = strlen($text);
        while ($len > 0 && $fpdi->GetStringWidth(substr($text, 0, $len) . $ellipsis) > $maxWidth) {
            $len--;
        }

        return substr($text, 0, $len) . $ellipsis;
    }
}
