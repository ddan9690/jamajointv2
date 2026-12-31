<?php

namespace App\Console\Commands;

use App\Services\Pdf\PdfReportStorageService;
use Illuminate\Console\Command;

class CleanupExpiredPdfReports extends Command
{
    protected $signature = 'pdf:cleanup-expired';

    protected $description = 'Delete expired examination result PDF reports and stale temporary segments.';

    public function handle(PdfReportStorageService $storage): int
    {
        $count = $storage->cleanupExpired();
        $this->info("Cleaned up {$count} expired PDF report record(s)/temp file(s).");

        return self::SUCCESS;
    }
}
