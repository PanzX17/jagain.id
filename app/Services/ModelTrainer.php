<?php

namespace App\Services;

use App\Models\Dataset;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Runs backend/train.py as a detached background process so retraining does not block the web request.
 * The Python script reports progress in storage/app/training/status.json and writes its output to train.log.
 */
class ModelTrainer
{
    // A run that has not reported anything for this long is considered dead (crashed / server restarted).
    private const STALE_AFTER_SECONDS = 1800;

    public function __construct(private DatasetManager $datasets)
    {
    }

    public function statusPath(): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . 'status.json';
    }

    public function logPath(): string
    {
        return $this->dir() . DIRECTORY_SEPARATOR . 'train.log';
    }

    public function status(): array
    {
        $status = is_file($this->statusPath())
            ? (json_decode((string) file_get_contents($this->statusPath()), true) ?: [])
            : [];
        $status += ['state' => 'idle'];

        if (in_array($status['state'], ['queued', 'running'], true)) {
            $last = strtotime($status['updated_at'] ?? $status['started_at'] ?? 'now');
            if (time() - $last > self::STALE_AFTER_SECONDS) {
                $status['state'] = 'failed';
                $status['error'] = 'Proses pelatihan berhenti tanpa laporan (kemungkinan server dimatikan).';
            }
        }

        $status['log_tail'] = $this->logTail();

        return $status;
    }

    public function isRunning(): bool
    {
        return in_array($this->status()['state'], ['queued', 'running'], true);
    }

    /**
     * @throws RuntimeException when a run is already active or the dataset selection cannot be trained on
     */
    public function start(string $startedBy): array
    {
        if ($this->isRunning()) {
            throw new RuntimeException('Pelatihan sedang berjalan. Tunggu sampai selesai.');
        }

        $enabled = Dataset::where('enabled', true)->get();
        if ($enabled->isEmpty()) {
            throw new RuntimeException('Aktifkan minimal satu dataset untuk pelatihan.');
        }
        if ($enabled->sum('normal_rows') < 2 || $enabled->sum('attack_rows') < 2) {
            throw new RuntimeException('Dataset aktif harus berisi contoh normal (label 0) dan serangan (label 1).');
        }
        if ($missing = $enabled->first(fn (Dataset $d) => !is_file($d->path()))) {
            throw new RuntimeException("File dataset \"{$missing->name}\" ({$missing->filename}) tidak ditemukan di folder Dataset.");
        }

        $this->datasets->writeManifest();

        $status = [
            'state' => 'queued',
            'step' => 'Menyiapkan proses',
            'started_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
            'started_by' => $startedBy,
        ];
        file_put_contents($this->statusPath(), json_encode($status, JSON_PRETTY_PRINT));
        file_put_contents($this->logPath(), '');

        $this->launch([
            config('waf.python_bin'),
            base_path('backend/train.py'),
            '--manifest', config('waf.dataset_manifest'),
            '--status', $this->statusPath(),
            '--log', $this->logPath(),
            '--reload-url', rtrim((string) config('waf.ai_url'), '/') . '/reload',
        ]);

        return $status;
    }

    private function launch(array $command): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            // create_new_console detaches the child so it keeps running after this request ends.
            // `php artisan serve` strips most environment variables from web requests. Without SYSTEMROOT,
            // Python on Windows cannot initialise sockets (WinError 10106) and dies before training starts.
            $windir = getenv('SYSTEMROOT') ?: (getenv('WINDIR') ?: 'C:\\Windows');
            $env = array_merge(getenv(), [
                'SYSTEMROOT' => $windir,
                'WINDIR' => $windir,
                'PYTHONIOENCODING' => 'utf-8',
            ]);
            $process = new Process($command, base_path(), $env, null, null);
            $process->setOptions(['create_new_console' => true]);
            $process->start();

            // Surface start-up failures (python not found, syntax error...) instead of a run stuck in "queued".
            usleep(700000);
            if (!$process->isRunning() && $process->getExitCode() !== 0) {
                $this->markFailed(trim($process->getErrorOutput() . ' ' . $process->getOutput())
                    ?: 'Python tidak bisa dijalankan (exit code ' . $process->getExitCode() . '). Periksa WAF_PYTHON di .env.');
            }

            return;
        }

        $cmd = implode(' ', array_map('escapeshellarg', $command));
        Process::fromShellCommandline("nohup {$cmd} > /dev/null 2>&1 &", base_path())->run();
    }

    private function markFailed(string $error): void
    {
        $status = json_decode((string) @file_get_contents($this->statusPath()), true) ?: [];
        // The script may already have reported something itself; only override a run that never started.
        if (($status['state'] ?? 'queued') === 'queued') {
            $status = array_merge($status, [
                'state' => 'failed',
                'step' => 'Gagal dijalankan',
                'error' => mb_substr($error, 0, 1000),
                'finished_at' => now()->toIso8601String(),
                'updated_at' => now()->toIso8601String(),
            ]);
            file_put_contents($this->statusPath(), json_encode($status, JSON_PRETTY_PRINT));
        }
    }

    private function logTail(int $lines = 40): string
    {
        if (!is_file($this->logPath())) {
            return '';
        }
        $all = file($this->logPath(), FILE_IGNORE_NEW_LINES) ?: [];

        return implode("\n", array_slice($all, -$lines));
    }

    private function dir(): string
    {
        $dir = config('waf.training_dir');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir;
    }
}
