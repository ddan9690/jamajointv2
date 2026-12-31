<?php

namespace App\Services\Pdf;

use App\Models\Exam;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PdfBrandingService
{
    private const ALLOWED_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/jpg',
        'image/gif',
        'image/webp',
        'image/svg+xml',
    ];

    /**
     * Build shared institutional header metadata for any PDF report.
     */
    public function buildHeaderContext(Exam $exam, string $reportTitle, ?int $snapshotVersion = null, ?string $schoolName = null): array
    {
        $exam->loadMissing(['academicYear:id,name', 'form:id,name', 'subject:id,name', 'gradingSystem:id,name']);

        $year = trim((string) ($exam->academicYear?->name ?? ''));
        $form = trim((string) ($exam->form?->name ?? ''));
        $subtitleParts = array_filter([$year, $form], static fn (string $v) => $v !== '');

        return [
            'exam_name' => mb_strtoupper(trim((string) $exam->name)),
            'exam_name_raw' => trim((string) $exam->name),
            'subtitle' => mb_strtoupper(implode(' | ', $subtitleParts)),
            'year' => $year,
            'form' => $form,
            'subject' => trim((string) ($exam->subject?->name ?? '')),
            'grading_system' => trim((string) ($exam->gradingSystem?->name ?? '')),
            'school_name' => $schoolName ? trim($schoolName) : null,
            'report_title' => mb_strtoupper(trim($reportTitle)),
            'logo_data_uri' => $this->resolveLogoDataUri($exam),
            'snapshot_version' => $snapshotVersion,
            'generated_at' => now()->format('d M Y, H:i'),
        ];
    }

    /**
     * Resolve exams.exam_logo reliably to a DOMPDF-safe base64 data URI.
     * Returns null cleanly if no logo is configured or the file is missing/invalid.
     */
    public function resolveLogoDataUri(Exam $exam): ?string
    {
        $logoPath = trim((string) ($exam->exam_logo ?? ''));
        if ($logoPath === '' || str_contains($logoPath, '..') || str_contains($logoPath, "\0")) {
            return null;
        }

        // Reject external URLs to keep DOMPDF offline & SSRF-safe.
        if (preg_match('#^https?://#i', $logoPath) === 1) {
            return null;
        }

        $relative = ltrim(preg_replace('#^/?storage/#i', '', $logoPath) ?? $logoPath, '/\\');

        foreach (['public', 'local'] as $diskName) {
            try {
                $disk = Storage::disk($diskName);
                if (! $disk->exists($relative)) {
                    continue;
                }

                $fullPath = $disk->path($relative);
                if (! is_file($fullPath) || ! is_readable($fullPath)) {
                    continue;
                }

                // Cap embedded logo size at 3 MB to avoid bloating every PDF render.
                $size = @filesize($fullPath);
                if ($size === false || $size <= 0 || $size > 3 * 1024 * 1024) {
                    continue;
                }

                $mime = $this->detectMimeType($fullPath);
                if ($mime === null || ! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
                    continue;
                }

                $contents = @file_get_contents($fullPath);
                if ($contents === false || $contents === '') {
                    continue;
                }

                return 'data:' . $mime . ';base64,' . base64_encode($contents);
            } catch (Throwable $e) {
                Log::warning("Could not load exam logo for exam {$exam->id} from {$diskName}: {$e->getMessage()}");
            }
        }

        return null;
    }

    private function detectMimeType(string $path): ?string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'svg') {
            return 'image/svg+xml';
        }

        $detected = @mime_content_type($path);
        if (is_string($detected) && $detected !== '') {
            return strtolower($detected);
        }

        return match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => null,
        };
    }
}
