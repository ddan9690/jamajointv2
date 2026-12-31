<?php

namespace App\Services\Pdf;

use App\Models\PdfReportGeneration;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PdfReportStorageService
{
    public const DISK = 'local';
    public const BASE_DIR = 'pdf-reports';
    public const TMP_DIR = 'pdf-reports/tmp';
    public const DEFAULT_TTL_HOURS = 2;

    public function ensureDirectories(): void
    {
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::BASE_DIR);
        $disk->makeDirectory(self::TMP_DIR);
    }

    public function makeRelativeOutputPath(string $reportType, int $examId, int $version, string $generationId): string
    {
        $safeType = preg_replace('/[^a-z0-9_-]/i', '', $reportType) ?: 'report';
        $safeId = preg_replace('/[^a-z0-9-]/i', '', $generationId) ?: Str::uuid()->toString();

        return self::BASE_DIR . "/{$safeType}-e{$examId}-v{$version}-{$safeId}.pdf";
    }

    public function makeTempFilePath(string $prefix = 'part'): string
    {
        $this->ensureDirectories();
        $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'part';
        $relative = self::TMP_DIR . "/{$safePrefix}-" . Str::uuid()->toString() . '.pdf';

        return Storage::disk(self::DISK)->path($relative);
    }

    public function absolutePath(string $relativePath): string
    {
        $this->assertSafeRelativePath($relativePath);

        return Storage::disk(self::DISK)->path($relativePath);
    }

    public function exists(string $relativePath): bool
    {
        if (! $this->isSafeRelativePath($relativePath)) {
            return false;
        }

        return Storage::disk(self::DISK)->exists($relativePath);
    }

    public function deleteFile(?string $relativePath): void
    {
        if (! is_string($relativePath) || $relativePath === '' || ! $this->isSafeRelativePath($relativePath)) {
            return;
        }

        try {
            Storage::disk(self::DISK)->delete($relativePath);
        } catch (Throwable) {
            // Best-effort cleanup
        }
    }

    /**
     * Safely delete an array of temporary absolute file paths generated inside TMP_DIR.
     *
     * @param  array<int, string>  $paths
     */
    public function deleteTempFiles(array $paths): void
    {
        $tmpRoot = realpath(Storage::disk(self::DISK)->path(self::TMP_DIR));

        foreach ($paths as $path) {
            if (! is_string($path) || $path === '' || ! is_file($path)) {
                continue;
            }

            $resolved = realpath($path);
            if ($resolved === false) {
                continue;
            }

            if ($tmpRoot !== false && str_starts_with($resolved, $tmpRoot)) {
                @unlink($resolved);
            }
        }
    }

    public function buildDownloadFilename(string $examSlug, string $reportType, int $version, ?string $schoolSlug = null): string
    {
        $cleanExam = Str::slug($examSlug) ?: 'exam';
        $label = match ($reportType) {
            PdfReportGeneration::TYPE_SCHOOL_RANKING => 'school-ranking',
            PdfReportGeneration::TYPE_MY_SCHOOL => 'my-school-' . (Str::slug($schoolSlug ?? 'results') ?: 'results'),
            PdfReportGeneration::TYPE_OVERALL_STUDENTS => 'overall-student-ranking',
            PdfReportGeneration::TYPE_TOP_STUDENTS => 'top-students',
            PdfReportGeneration::TYPE_ALL_REPORTS => 'all-reports',
            default => 'results-report',
        };

        return "{$cleanExam}-{$label}-v{$version}.pdf";
    }

    /**
     * Remove expired or orphaned report PDFs and stale temp chunks.
     */
    public function cleanupExpired(): int
    {
        $deletedCount = 0;

        $expired = PdfReportGeneration::query()
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('status', PdfReportGeneration::STATUS_COMPLETED)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now());
                })->orWhere(function ($sub) {
                    $sub->where('status', PdfReportGeneration::STATUS_FAILED)
                        ->where('updated_at', '<=', now()->subHours(6));
                });
            })
            ->get();

        foreach ($expired as $record) {
            if ($record->file_path) {
                $this->deleteFile($record->file_path);
            }
            $record->delete();
            $deletedCount++;
        }

        // Remove stale temp files older than 2 hours
        $tmpRoot = Storage::disk(self::DISK)->path(self::TMP_DIR);
        if (is_dir($tmpRoot)) {
            $cutoff = time() - (2 * 3600);
            foreach (glob($tmpRoot . DIRECTORY_SEPARATOR . '*.pdf') ?: [] as $file) {
                if (is_file($file) && @filemtime($file) < $cutoff) {
                    @unlink($file);
                    $deletedCount++;
                }
            }
        }

        return $deletedCount;
    }

    private function isSafeRelativePath(string $relativePath): bool
    {
        if ($relativePath === '' || str_contains($relativePath, '..') || str_contains($relativePath, "\0")) {
            return false;
        }

        $normalized = str_replace('\\', '/', $relativePath);

        return str_starts_with($normalized, self::BASE_DIR . '/');
    }

    private function assertSafeRelativePath(string $relativePath): void
    {
        if (! $this->isSafeRelativePath($relativePath)) {
            throw new \InvalidArgumentException('Invalid report storage path.');
        }
    }
}
