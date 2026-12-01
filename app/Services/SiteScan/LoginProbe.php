<?php

namespace App\Services\SiteScan;

/**
 * Cek 8 (enumerasi username). Batas DIPAKSA di kode, bukan sekadar konvensi: satu instance tidak dapat
 * mengirim lebih dari MAX_REQUESTS percobaan login, dengan jeda DELAY_SECONDS di antaranya, apa pun cara
 * pemanggilnya. Tidak ada daftar username dan tidak ada password nyata: nilainya konstanta di bawah.
 */
final class LoginProbe
{
    public const MAX_REQUESTS = 2;
    public const DELAY_SECONDS = 3;
    public const FAKE_USER = 'cekusername_tidakada_9f3x';
    public const FAKE_PASSWORD = 'bukan-password-nyata-0000';

    private int $sent = 0;

    /** @param \Closure(array $form): array{status:int,text:string,ms:int} $post */
    public function __construct(private \Closure $post)
    {
    }

    public function sent(): int
    {
        return $this->sent;
    }

    /**
     * @param  array<string,string>  $baseForm  field tersembunyi (token CSRF dll.) hasil membaca form
     * @return array{unknown:array,empty:array}|null  null bila batas percobaan sudah habis
     */
    public function run(string $userField, string $passField, array $baseForm): ?array
    {
        if ($this->sent >= self::MAX_REQUESTS) {
            return null;
        }
        $unknown = $this->send($baseForm + [$userField => self::FAKE_USER, $passField => self::FAKE_PASSWORD]);
        $empty = $this->send($baseForm + [$userField => '', $passField => self::FAKE_PASSWORD]);

        return ($unknown && $empty) ? ['unknown' => $unknown, 'empty' => $empty] : null;
    }

    private function send(array $form): ?array
    {
        if ($this->sent >= self::MAX_REQUESTS) {
            return null; // tidak pernah melebihi batas
        }
        if ($this->sent > 0) {
            PassiveChecks::pause(self::DELAY_SECONDS);
        }
        $this->sent++;

        return ($this->post)($form);
    }
}
