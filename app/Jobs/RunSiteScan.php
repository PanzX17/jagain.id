<?php

namespace App\Jobs;

use App\Models\SiteScan;
use App\Services\SiteScan\SiteScanRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Pemindaian berjalan di latar belakang (queue), tidak pernah di dalam request HTTP.
 * Batas keras 30 menit: $timeout (dipakai worker yang punya pcntl) + deadline internal di SiteScanRunner
 * (berlaku juga di Windows tanpa pcntl). tries=1: scan tidak diulang otomatis.
 */
class RunSiteScan implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1860;

    public function __construct(public SiteScan $scan)
    {
    }

    public function handle(SiteScanRunner $runner): void
    {
        $scan = $this->scan->fresh();
        if (!$scan || $scan->status !== 'queued') {
            return; // sudah diproses / dibatalkan
        }
        $runner->run($scan);
    }

    public function failed(\Throwable $e): void
    {
        $scan = $this->scan->fresh();
        if ($scan && in_array($scan->status, SiteScan::ACTIVE, true)) {
            app(SiteScanRunner::class)->fail($scan, 'Job dihentikan: ' . mb_substr($e->getMessage(), 0, 200));
        }
    }
}
