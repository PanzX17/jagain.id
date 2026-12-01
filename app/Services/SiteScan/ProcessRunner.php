<?php

namespace App\Services\SiteScan;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Menjalankan tool eksternal: daftar argumen (tanpa shell), timeout keras, lingkungan dibersihkan
 * sehingga APP_KEY / kredensial DB dari proses PHP tidak diwariskan ke tool.
 */
class ProcessRunner
{
    private const KEEP_ENV = ['PATH', 'Path', 'HOME', 'USERPROFILE', 'SYSTEMROOT', 'SystemRoot', 'WINDIR', 'TEMP', 'TMP', 'TMPDIR', 'LANG', 'LC_ALL', 'APPDATA', 'LOCALAPPDATA', 'PROGRAMDATA', 'ProgramFiles', 'ProgramFiles(x86)', 'COMSPEC', 'PATHEXT', 'USERNAME'];

    /** Path executable bila ada, selain itu null. */
    public static function find(string $bin): ?string
    {
        if (str_contains($bin, '/') || str_contains($bin, '\\')) {
            return is_file($bin) ? $bin : null;
        }

        return (new ExecutableFinder())->find($bin);
    }

    /**
     * @param  array<int,string>  $command
     * @return array{exit:int|null,out:string,err:string}
     *
     * @throws \Symfony\Component\Process\Exception\ProcessTimedOutException
     */
    public static function run(array $command, int $timeout): array
    {
        $env = [];
        foreach (array_keys(getenv()) as $name) {
            if (!in_array($name, self::KEEP_ENV, true)) {
                $env[$name] = false; // false = hapus dari lingkungan proses anak
            }
        }
        $p = new Process($command, sys_get_temp_dir(), $env, null, max(1, $timeout));
        $p->run();

        return ['exit' => $p->getExitCode(), 'out' => $p->getOutput(), 'err' => $p->getErrorOutput()];
    }

    public static function version(string $path, string $flag = '--version'): string
    {
        try {
            $r = self::run([$path, $flag], 15);
            $lines = preg_split('/\R/', trim($r['out'] . "\n" . $r['err']));
            $line = '';
            foreach ($lines as $l) {
                if (preg_match('/\d+\.\d+/', $l)) { // baris pertama yang memuat nomor versi
                    $line = trim(preg_replace(['/\e\[[0-9;]*m/', '/^\[[A-Z]+\]\s*/'], '', $l));
                    break;
                }
            }

            return mb_substr($line, 0, 160) ?: 'unknown';
        } catch (\Throwable) {
            return 'unknown';
        }
    }
}
