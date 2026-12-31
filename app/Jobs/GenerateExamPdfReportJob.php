<?php

namespace App\Jobs;

use App\Models\PdfReportGeneration;
use App\Services\Pdf\PdfReportGenerationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateExamPdfReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 900;

    public function __construct(
        public string $generationId,
    ) {
    }

    public function handle(PdfReportGenerationService $generationService): void
    {
        $generation = PdfReportGeneration::find($this->generationId);
        if (! $generation || $generation->status === PdfReportGeneration::STATUS_COMPLETED) {
            return;
        }

        $generationService->generate($generation);
    }
}
