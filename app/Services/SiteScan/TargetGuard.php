<?php

namespace App\Services\SiteScan;

/**
 * Guard SSRF untuk fitur Uji Keamanan Website (threat-model: fitur ini adalah sink HTTP keluar pertama
 * yang URL-nya berasal dari pengguna). Dipakai di request DAN di dalam job, dan setiap redirect.
 *
 * - hanya http/https, tanpa userinfo, port terbatas
 * - hostname harus FQDN publik (bukan localhost/single-label) atau IP publik literal
 * - SEMUA hasil DNS harus publik; satu saja privat → ditolak
 * - IP hasil resolusi dikembalikan agar koneksi di-pin (anti DNS-rebinding)
 */
class TargetGuard
{

    private const BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];
    private const BLOCKED_V6 = ['::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8'];

    /** @var null|callable(string): array<string> hanya untuk tes */
    public static $resolver = null;

    /**
     * @return array{scheme:string,host:string,port:int,url:string,domain:string,ips:array<int,string>}
     * @throws TargetRejected
     */
    public static function resolve(string $input): array
    {
        $input = trim($input);
        if ($input === '' || strlen($input) > 600 || preg_match('/[\s\x00-\x1f\x7f\\\\]/', $input)) {
            throw new TargetRejected('Domain tidak valid.');
        }
        if (!preg_match('#^[a-z][a-z0-9+.\-]*://#i', $input)) {
            $input = 'https://' . $input;
        }

        $parts = parse_url($input);
        if ($parts === false || empty($parts['host'])) {
            throw new TargetRejected('URL tidak valid.');
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new TargetRejected('Hanya URL http atau https yang diizinkan.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new TargetRejected('URL tidak boleh memuat nama pengguna/kata sandi.');
        }

        $host = strtolower(rtrim(trim($parts['host'], '[]'), '.'));
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            throw new TargetRejected('Nomor port tidak valid (1-65535).');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips = [$host];
        } else {
            // Bentuk IP "aneh" (desimal/oktal/heksa) ditolak, bukan di-resolve.
            if (preg_match('/^(0x[0-9a-f]+|\d+)(\.(0x[0-9a-f]+|\d+))*$/i', $host)) {
                throw new TargetRejected('Format alamat IP tidak dikenali. Gunakan nama domain.');
            }
            if (!preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
                throw new TargetRejected('Nama domain tidak valid (harus berupa domain lengkap, mis. contoh.co.id).');
            }
            if (preg_match('/\.(localhost|local|internal|intranet|lan|home|corp|test|invalid|onion)$/', $host)) {
                throw new TargetRejected('Domain internal/lokal tidak diizinkan.');
            }
            $ips = self::dns($host);
            if ($ips === []) {
                throw new TargetRejected('Domain tidak dapat di-resolve (DNS tidak ditemukan).');
            }
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new TargetRejected('Target ditolak: alamat IP privat/loopback/link-local tidak boleh dipindai (' . $ip . ').');
            }
        }

        $default = $scheme === 'https' ? 443 : 80;
        $path = $parts['path'] ?? '/';
        $hostForUrl = str_contains($host, ':') ? "[{$host}]" : $host;

        return [
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'url' => "{$scheme}://{$hostForUrl}" . ($port !== $default ? ":{$port}" : '') . ($path === '' ? '/' : $path),
            'domain' => $host . ($port !== $default ? ":{$port}" : ''),
            'ips' => array_values(array_unique($ips)),
        ];
    }

    /** @return array<int,string> */
    private static function dns(string $host): array
    {
        if (self::$resolver) {
            return (self::$resolver)($host);
        }
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $r) {
            $ips[] = $r['ip'] ?? $r['ipv6'] ?? null;
        }
        if ($ips === []) {
            $ips = @gethostbynamel($host) ?: [];
        }

        return array_values(array_filter($ips));
    }

    public static function isPublicIp(string $ip): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        if (strlen($bin) === 4) {
            foreach (self::BLOCKED_V4 as $c) {
                if (self::inCidr($ip, $c)) {
                    return false;
                }
            }

            return true;
        }

        // IPv6: alamat yang menyisipkan IPv4 diperiksa sebagai IPv4.
        if (self::inCidr($ip, '::ffff:0:0/96') || self::inCidr($ip, '64:ff9b::/96')) {
            return self::isPublicIp(inet_ntop(substr($bin, 12, 4)));
        }
        if (self::inCidr($ip, '2002::/16')) {
            return self::isPublicIp(inet_ntop(substr($bin, 2, 4)));
        }
        foreach (self::BLOCKED_V6 as $c) {
            if (self::inCidr($ip, $c)) {
                return false;
            }
        }
        // ::a.b.c.d (IPv4-compatible, usang) dan seluruh 0::/8 dianggap tidak publik.
        if (self::inCidr($ip, '::/8')) {
            return false;
        }

        return true;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;

        return (ord($a[$bytes]) & $mask) === (ord($b[$bytes]) & $mask);
    }
}
