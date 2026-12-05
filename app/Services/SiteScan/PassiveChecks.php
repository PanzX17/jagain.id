<?php

namespace App\Services\SiteScan;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Cakupan tambahan, SEMUA pasif: membaca respons yang ada atau satu GET sederhana. Tidak ada payload serangan,
 * tidak ada brute-force, tidak mengubah state target. Satu-satunya pengecualian terbatas adalah cek 8
 * (lihat LoginProbe: maksimal 2 percobaan, jeda 3 detik, hanya kedalaman Menyeluruh).
 *
 * Semua request lewat closure $fetch milik SiteScanRunner (IP di-pin, tanpa redirect, ada batas total request).
 */
class PassiveChecks
{
    public const REDIRECT_PARAMS = ['next', 'redirect', 'redirect_uri', 'redirect_url', 'return', 'return_url', 'returnto', 'url', 'continue', 'goto', 'dest', 'destination'];
    public const OPEN_REDIRECT_MARKER = 'https://example-safe-check.invalid';
    public const EXPOSED_PATHS = ['/.env', '/.git/HEAD', '/.well-known/security.txt', '/wp-config.php.bak', '/backup.zip', '/.DS_Store', '/phpinfo.php', '/server-status', '/storage/logs/laravel.log'];

    /** @var null|callable(): void hanya untuk tes: pengganti sleep */
    public static $sleeper = null;
    /** @var null|callable(string,string): array<int,string> hanya untuk tes: resolver TXT */
    public static $txtResolver = null;

    /**
     * @param  \Closure  $add    fn(severity, category, title, evidence, source)
     * @param  \Closure  $fetch  fn(array $target, string $path, array $opt = []): Response   opt: method, headers, form, stream
     * @param  \Closure  $base   fn(array $target): array{0:Response,1:array}   respons halaman utama (di-cache)
     */
    public function __construct(private \Closure $add, private \Closure $fetch, private \Closure $base, private string $depth = 'standar')
    {
    }

    public static function pause(int $seconds): void
    {
        self::$sleeper ? (self::$sleeper)($seconds) : sleep($seconds);
    }

    // ── 1. Cookie & sesi ────────────────────────────────────────────────────

    public function cookies(array $t): void
    {
        [$res, $cur] = ($this->base)($t);
        $https = $cur['scheme'] === 'https';
        $cookies = $res->toPsrResponse()->getHeader('Set-Cookie');
        if (!$cookies) {
            $this->add('info', 'scan.skipped', 'Tidak ada cookie pada halaman utama', 'Respons halaman utama tidak memuat Set-Cookie; cookie yang dibuat setelah login tidak diperiksa.', 'cookies');

            return;
        }
        foreach ($cookies as $c) {
            $name = trim(strtok($c, '=') ?: '?');
            // Cookie token CSRF (XSRF-TOKEN dll.) memang harus terbaca JavaScript, jadi bukan cookie sesi.
            $isSession = !preg_match('/xsrf|csrf/i', $name) && preg_match('/sess|sid|auth|token|jwt|login|laravel_session|phpsessid|connect\.sid/i', $name) === 1;
            $missing = [];
            if (!preg_match('/;\s*httponly/i', $c)) {
                $missing[] = 'HttpOnly';
            }
            if ($https && !preg_match('/;\s*secure/i', $c)) {
                $missing[] = 'Secure';
            }
            $noSameSite = !preg_match('/;\s*samesite/i', $c);
            if ($missing && $isSession) {
                $this->add('medium', 'cookie.session', "Cookie sesi \"{$name}\" tanpa " . implode('/', $missing), 'Hanya nama dan atribut yang dicatat; nilai cookie tidak disimpan.', 'cookies');
            } elseif ($missing || $noSameSite) {
                $all = array_merge($missing, $noSameSite ? ['SameSite'] : []);
                $this->add('low', 'cookie.flags', "Cookie \"{$name}\" tanpa " . implode('/', $all), 'Hanya nama dan atribut yang dicatat; nilai cookie tidak disimpan.', 'cookies');
            } elseif ($isSession && $noSameSite) {
                $this->add('low', 'cookie.flags', "Cookie sesi \"{$name}\" tanpa SameSite", 'Hanya nama dan atribut yang dicatat.', 'cookies');
            }
        }
    }

    // ── 2. CORS ─────────────────────────────────────────────────────────────

    public function cors(array $t): void
    {
        $origin = 'https://cek-' . bin2hex(random_bytes(4)) . '.invalid';
        $res = ($this->fetch)($t, '/', ['headers' => ['Origin' => $origin]]);
        $acao = trim($res->header('Access-Control-Allow-Origin'));
        $creds = strtolower(trim($res->header('Access-Control-Allow-Credentials'))) === 'true';
        if ($acao === '') {
            return;
        }
        if ($acao === $origin) {
            $this->add($creds ? 'high' : 'medium', 'cors.misconfig', $creds ? 'CORS merefleksikan origin sembarang dengan credentials' : 'CORS merefleksikan origin sembarang',
                "Origin acak {$origin} dipantulkan di Access-Control-Allow-Origin" . ($creds ? ' dan Access-Control-Allow-Credentials: true.' : '.'), 'cors');
        } elseif ($acao === '*' && $creds) {
            $this->add('high', 'cors.misconfig', 'CORS "*" digabung Allow-Credentials: true', 'Kombinasi ini tidak valid dan menandakan salah konfigurasi.', 'cors');
        } elseif ($acao === '*') {
            $this->add('low', 'cors.wildcard', 'CORS memakai wildcard "*"', 'Access-Control-Allow-Origin: * tanpa credentials; aman untuk konten publik, tinjau bila API memuat data non-publik.', 'cors');
        }
    }

    // ── 3. Clickjacking (hanya bila cakupan "Header" tidak dipilih; kalau dipilih sudah tercakup di sana) ──

    public function clickjacking(array $t): void
    {
        [$res] = ($this->base)($t);
        if ($res->header('X-Frame-Options') === '' && !preg_match('/frame-ancestors/i', $res->header('Content-Security-Policy'))) {
            $this->add('low', 'header.framing', 'Tidak ada perlindungan clickjacking', 'Tidak ada X-Frame-Options maupun CSP frame-ancestors.', 'clickjacking');
        }
    }

    // ── 4. Open redirect ────────────────────────────────────────────────────

    public function openRedirect(array $t): void
    {
        [$res, $cur] = ($this->base)($t);
        $doc = self::dom($res->body());
        $seen = [];
        foreach ($doc?->getElementsByTagName('a') ?? [] as $a) {
            $p = parse_url(html_entity_decode((string) $a->getAttribute('href')));
            if (!$p || (isset($p['host']) && strtolower($p['host']) !== $cur['host']) || empty($p['query'])) {
                continue;
            }
            parse_str($p['query'], $q);
            foreach ($q as $k => $_) {
                if (in_array(strtolower((string) $k), self::REDIRECT_PARAMS, true)) {
                    $seen[($p['path'] ?? '/') . '|' . $k] = [$p['path'] ?? '/', $q, (string) $k];
                }
            }
        }
        if (!$seen) {
            $this->add('info', 'scan.skipped', 'Open redirect: tidak ada parameter redirect terlihat', 'Tidak ada tautan di halaman utama yang memakai parameter next/redirect/return/url/continue; tidak menebak parameter.', 'open_redirect');

            return;
        }
        foreach (array_slice($seen, 0, 5) as [$path, $q, $param]) { // maksimal 5 request
            $q[$param] = self::OPEN_REDIRECT_MARKER;
            $res = ($this->fetch)($t, $path . '?' . http_build_query($q));
            $loc = $res->header('Location');
            if ($res->status() >= 300 && $res->status() < 400 && preg_match('#^(https?:)?//example-safe-check\.invalid#i', $loc)) {
                $this->add('medium', 'redirect.open', "Open redirect pada parameter \"{$param}\"", "GET {$path}?{$param}=… → HTTP {$res->status()} Location diarahkan ke domain uji tanpa validasi. Redirect tidak diikuti.", 'open_redirect');
            }
        }
    }

    // ── 5. Error verbose ────────────────────────────────────────────────────

    public function errorVerbose(array $t): void
    {
        [$base] = ($this->base)($t);
        $res = ($this->fetch)($t, '/__cek-404-acak__');
        $hits = array_diff(self::errorSignals($res->body()), self::errorSignals($base->body()));
        if ($hits) {
            $this->add('low', 'error.verbose', 'Halaman error menampilkan detail internal', 'Terdeteksi pada halaman 404 acak: ' . implode(', ', $hits) . ' (HTTP ' . $res->status() . ').', 'error_verbose');
        }
    }

    /** @return array<int,string> */
    private static function errorSignals(string $body): array
    {
        $body = substr($body, 0, 200000);
        $map = [
            'stack trace' => '/stack trace|traceback \(most recent call last\)|at [\w\\\\.]+\([^)]*\) in |#\d+ [\/\\\\][\w\/\\\\.\-]+\.php\(\d+\)/i',
            'path server' => '/(\/var\/www|\/home\/[\w.-]+\/|\/usr\/(local\/)?(lib|share)|[A-Z]:\\\\(inetpub|xampp|laragon|wamp|users)[\\\\\w.\- ]*)/i',
            'nama/versi framework' => '/(whoops!|laravel\s+\d+\.\d+|symfony\\\\component|django\s+version|werkzeug\/|asp\.net\s+version|express\/\d|php\/\d+\.\d+\.\d+|apache\/\d+\.\d+\.\d+ \(|nginx\/\d+\.\d+)/i',
            'debug mode' => '/(debug\s*=\s*true|app_debug|debugbar|the above exception was the direct cause)/i',
        ];

        return array_keys(array_filter($map, fn ($re) => preg_match($re, $body) === 1));
    }

    // ── 6. CSRF pada form ───────────────────────────────────────────────────

    public function csrf(array $t): void
    {
        [$res, $cur] = ($this->base)($t);
        $pages = [[$res->body(), $res]];
        $login = ($this->fetch)($t, '/login');
        if ($login->status() === 200) {
            $pages[] = [$login->body(), $login];
        }
        $checked = 0;
        foreach ($pages as [$html, $r]) {
            $doc = self::dom($html);
            if (!$doc) {
                continue;
            }
            $hasMeta = (bool) preg_match('/<meta[^>]+name=["\']?(csrf-token|csrf-param|_csrf)/i', $html);
            $hasCookie = (bool) preg_grep('/^(XSRF-TOKEN|csrftoken|_csrf|CSRF-TOKEN)=/i', $r->toPsrResponse()->getHeader('Set-Cookie'));
            foreach ($doc->getElementsByTagName('form') as $form) {
                if (strtolower($form->getAttribute('method')) !== 'post' || $checked >= 8) {
                    continue;
                }
                $names = [];
                foreach ($form->getElementsByTagName('input') as $in) {
                    $names[] = strtolower((string) $in->getAttribute('name'));
                }
                $ident = strtolower($form->getAttribute('action') . ' ' . $form->getAttribute('id') . ' ' . $form->getAttribute('role'));
                if (preg_match('/search|cari|query/', $ident) || ($names && !array_diff($names, ['q', 's', 'search', 'query', 'keyword', 'cari']))) {
                    continue; // form pencarian tidak mengubah state
                }
                $checked++;
                $hasField = (bool) preg_grep('/csrf|_token|authenticity_token|xsrf|requestverificationtoken|nonce/', $names);
                if (!$hasField && !$hasMeta && !$hasCookie) {
                    $this->add('medium', 'csrf.missing', 'Form POST tanpa token CSRF terlihat', 'Form action "' . mb_substr($form->getAttribute('action') ?: '(halaman ini)', 0, 120) . '" tidak punya field tersembunyi/meta/cookie token CSRF. Perlindungan via header atau SameSite tidak dapat dibaca dari HTML.', 'csrf');
                }
            }
        }
        if ($checked === 0) {
            $this->add('info', 'scan.skipped', 'CSRF: tidak ada form POST pengubah state terlihat', 'Halaman utama dan /login tidak memuat form POST (selain pencarian).', 'csrf');
        }
    }

    // ── 7. JWT (hanya baca header, tanpa verifikasi/pemalsuan) ──────────────

    public function jwt(array $t): void
    {
        [$res] = ($this->base)($t);
        $hay = $res->body() . "\n" . json_encode($res->headers()) . "\n" . implode("\n", $res->toPsrResponse()->getHeader('Set-Cookie'));
        preg_match_all('/eyJ[A-Za-z0-9_-]{5,}\.eyJ[A-Za-z0-9_-]{5,}\.[A-Za-z0-9_-]*/', $hay, $m);
        $found = array_slice(array_unique($m[0]), 0, 3);
        if (!$found) {
            $this->add('info', 'scan.skipped', 'Tidak ada JWT terlihat pada respons', 'Token di localStorage tidak dapat dibaca dari sisi server; hanya cookie, header, dan isi respons halaman utama yang diperiksa.', 'jwt');

            return;
        }
        $jwks = null;
        foreach ($found as $tok) {
            $hdr = json_decode((string) base64_decode(strtr(explode('.', $tok)[0], '-_', '+/'), true), true);
            $alg = is_array($hdr) ? (string) ($hdr['alg'] ?? '') : '';
            // Nilai token TIDAK disimpan atau ditampilkan; hanya field alg.
            if (strtolower($alg) === 'none') {
                $this->add('critical', 'jwt.alg-none', 'JWT memakai alg "none"', 'Header JWT yang terekspos menyatakan alg=none (tanpa tanda tangan). Token tidak ditampilkan.', 'jwt');
            } elseif (str_starts_with(strtoupper($alg), 'HS')) {
                $jwks ??= ($this->fetch)($t, '/.well-known/jwks.json');
                if ($jwks->status() === 200 && str_contains($jwks->body(), '"keys"')) {
                    $this->add('medium', 'jwt.confusion', "JWT memakai {$alg} padahal JWKS (kunci publik) tersedia", 'Indikasi potensi algorithm confusion; tidak dibuktikan dan tidak ada token palsu yang dicoba.', 'jwt');
                } else {
                    $this->add('info', 'jwt.alg', "JWT terdeteksi (alg {$alg})", 'Tidak ada indikasi kunci publik/privat; hanya informasi.', 'jwt');
                }
            } else {
                $this->add('info', 'jwt.alg', 'JWT terdeteksi (alg ' . mb_substr($alg ?: '?', 0, 12) . ')', 'Hanya header yang dibaca.', 'jwt');
            }
        }
    }

    // ── 8. Enumerasi username (opsional, hanya Menyeluruh, maks 2 request) ──

    public function loginEnum(array $t): void
    {
        if ($this->depth !== 'menyeluruh') {
            $this->add('info', 'scan.skipped', 'Enumerasi username dilewati', 'Hanya berjalan pada kedalaman Menyeluruh.', 'login_enum');

            return;
        }
        // Dibatasi lagi per domain: satu kali per jam, walau scan diulang.
        if (!Cache::add('sitescan:loginprobe:' . $t['host'], 1, 3600)) {
            $this->add('info', 'scan.skipped', 'Enumerasi username dilewati', 'Sudah dijalankan untuk domain ini dalam 1 jam terakhir (batas keras 2 percobaan).', 'login_enum');

            return;
        }
        $page = ($this->fetch)($t, '/login');
        $doc = $page->status() === 200 ? self::dom($page->body()) : null;
        $form = null;
        foreach ($doc?->getElementsByTagName('form') ?? [] as $f) {
            foreach ($f->getElementsByTagName('input') as $in) {
                if (strtolower($in->getAttribute('type')) === 'password') {
                    $form = $f;
                    break 2;
                }
            }
        }
        if (!$form || strtolower($form->getAttribute('method')) !== 'post') {
            $this->add('info', 'scan.skipped', 'Form login tidak ditemukan di /login', 'Tidak ada percobaan login yang dikirim.', 'login_enum');

            return;
        }
        $user = $pass = null;
        $hidden = [];
        foreach ($form->getElementsByTagName('input') as $in) {
            $type = strtolower($in->getAttribute('type') ?: 'text');
            $name = $in->getAttribute('name');
            if ($name === '') {
                continue;
            }
            if ($type === 'password') {
                $pass ??= $name;
            } elseif (in_array($type, ['text', 'email'], true)) {
                $user ??= $name;
            } elseif ($type === 'hidden') {
                $hidden[$name] = $in->getAttribute('value');
            }
        }
        $action = $form->getAttribute('action') ?: '/login';
        $ap = parse_url($action);
        if (!$user || !$pass || (isset($ap['host']) && strtolower($ap['host']) !== $t['host'])) {
            $this->add('info', 'scan.skipped', 'Form login tidak dapat dipakai untuk uji ini', 'Field username/password tidak jelas atau action mengarah ke host lain.', 'login_enum');

            return;
        }
        $cookie = implode('; ', array_map(fn ($c) => strtok($c, ';'), $page->toPsrResponse()->getHeader('Set-Cookie')));
        $path = ($ap['path'] ?? '/login') . (isset($ap['query']) ? '?' . $ap['query'] : '');

        $probe = new LoginProbe(function (array $formData) use ($t, $path, $cookie) {
            $t0 = microtime(true);
            $r = ($this->fetch)($t, $path, ['method' => 'POST', 'form' => $formData, 'headers' => $cookie !== '' ? ['Cookie' => $cookie] : [], 'login_probe' => true]);

            return ['status' => $r->status(), 'text' => trim(preg_replace('/\s+/', ' ', strip_tags(substr($r->body(), 0, 100000)))), 'ms' => (int) round((microtime(true) - $t0) * 1000)];
        });
        $res = $probe->run($user, $pass, $hidden);
        if (!$res) {
            return;
        }
        $marker = '/(user|pengguna|akun|username|email|account).{0,40}(tidak (ditemukan|terdaftar|ada|dikenal)|not found|does not exist|doesn.t exist|unknown|no such)|(tidak ada|no) (user|akun|account)/i';
        $known = preg_match($marker, $res['unknown']['text']) === 1 && preg_match($marker, $res['empty']['text']) !== 1;
        $ev = "Percobaan {$probe->sent()} dari maks " . LoginProbe::MAX_REQUESTS . '. Waktu respons: username tidak ada ' . $res['unknown']['ms'] . ' ms, kosong ' . $res['empty']['ms'] . ' ms.';
        if ($known) {
            $this->add('low', 'login.enum', 'Pesan login membedakan "user tidak ada" dari kegagalan lain', $ev . ' Pesan untuk username fiktif menyebut bahwa pengguna tidak ada.', 'login_enum');
        } else {
            $this->add('info', 'login.enum', 'Tidak terlihat pembedaan pesan login', $ev, 'login_enum');
        }
    }

    // ── 10. DNS & email ─────────────────────────────────────────────────────

    public function dnsEmail(array $t): void
    {
        $host = $t['host'];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->add('info', 'scan.skipped', 'DNS & email dilewati', 'Target berupa alamat IP.', 'dns_email');

            return;
        }
        $names = [$host];
        $parts = explode('.', $host);
        if (count($parts) > 2) {
            $names[] = implode('.', array_slice($parts, 1)); // domain induk
        }
        $spf = $dmarc = null;
        foreach ($names as $n) {
            $spf ??= self::firstTxt($n, '/^v=spf1/i');
            $dmarc ??= self::firstTxt('_dmarc.' . $n, '/^v=dmarc1/i');
        }
        $dkim = [];
        foreach (['default', 'google', 'selector1', 'selector2', 'k1', 'mail', 'dkim', 's1', 's2'] as $sel) {
            foreach ($names as $n) {
                if (self::firstTxt("{$sel}._domainkey.{$n}", '/v=dkim1|p=/i')) {
                    $dkim[$sel] = true;
                }
            }
        }
        if (!$spf) {
            $this->add('low', 'dns.spf', 'Record SPF tidak ditemukan', 'Tidak ada TXT v=spf1 pada ' . implode(' / ', $names) . '.', 'dns_email');
        }
        if (!$dmarc) {
            $this->add('low', 'dns.dmarc', 'Record DMARC tidak ditemukan', 'Tidak ada TXT v=DMARC1 pada _dmarc.' . $names[0] . '.', 'dns_email');
        } elseif (preg_match('/;\s*p\s*=\s*none/i', $dmarc) || !preg_match('/p\s*=/i', $dmarc)) {
            $this->add('low', 'dns.dmarc', 'Kebijakan DMARC "none"', 'Policy p=none hanya memantau dan tidak menolak email palsu.', 'dns_email');
        }
        $this->add('info', 'dns.dkim', $dkim ? 'DKIM terdeteksi (selector: ' . implode(', ', array_keys($dkim)) . ')' : 'DKIM tidak ditemukan pada selector umum', 'Hanya selector umum yang dicek; tidak ditemukannya tidak berarti DKIM tidak ada.', 'dns_email');
    }

    private static function firstTxt(string $name, string $regex): ?string
    {
        $records = self::$txtResolver ? (self::$txtResolver)($name, 'TXT') : array_map(fn ($r) => (string) ($r['txt'] ?? ''), @dns_get_record($name, DNS_TXT) ?: []);
        foreach ($records as $r) {
            if (preg_match($regex, trim($r))) {
                return trim($r);
            }
        }

        return null;
    }

    // ── 11. File/endpoint terekspos ─────────────────────────────────────────

    public function exposedFiles(array $t): void
    {
        $leaks = 0;
        foreach (self::EXPOSED_PATHS as $i => $path) {
            if ($i > 0) {
                self::pause(1); // satu-satu dengan jeda, tidak paralel
            }
            $res = ($this->fetch)($t, $path, ['stream' => true]);
            if ($res->status() !== 200) {
                continue;
            }
            $head = (string) $res->toPsrResponse()->getBody()->read(4096);
            $ct = strtolower($res->header('Content-Type'));
            $sev = null;
            $why = '';
            if ($path === '/.env' && preg_match('/^[A-Z][A-Z0-9_]*\s*=\s*\S+/m', $head) && preg_match('/KEY|SECRET|PASSWORD|DB_|TOKEN/', $head)) {
                [$sev, $why] = ['critical', 'Isi berformat .env dengan variabel rahasia (nilai tidak disimpan).'];
            } elseif ($path === '/.git/HEAD' && preg_match('/^ref:\s*refs\//', $head)) {
                [$sev, $why] = ['critical', 'Repositori git terbuka (HEAD terbaca).'];
            } elseif ($path === '/wp-config.php.bak' && preg_match('/DB_PASSWORD|DB_NAME|AUTH_KEY/', $head)) {
                [$sev, $why] = ['critical', 'Backup wp-config berisi konfigurasi basis data (nilai tidak disimpan).'];
            } elseif ($path === '/backup.zip' && (str_starts_with($head, 'PK') || str_contains($ct, 'zip'))) {
                [$sev, $why] = ['critical', 'Arsip backup dapat diunduh publik.'];
            } elseif ($path === '/.DS_Store' && str_contains($head, 'Bud1')) {
                [$sev, $why] = ['medium', 'File .DS_Store membuka daftar nama file di direktori.'];
            } elseif ($path === '/phpinfo.php' && preg_match('/PHP Version|phpinfo\(\)/i', $head)) {
                [$sev, $why] = ['high', 'Halaman phpinfo() terbuka: membuka versi PHP, modul, path server, dan konfigurasi.'];
            } elseif ($path === '/server-status' && preg_match('/Apache Server Status|Server Version:/i', $head)) {
                [$sev, $why] = ['medium', 'Halaman status Apache terbuka untuk publik: membuka klien dan URL yang sedang diproses.'];
            } elseif ($path === '/storage/logs/laravel.log' && preg_match('/\.(ERROR|WARNING|INFO|DEBUG): |\[stacktrace\]/', $head)) {
                [$sev, $why] = ['high', 'Log aplikasi Laravel dapat dibaca publik (isi tidak disimpan): sering memuat stack trace, path, dan data pengguna.'];
            } elseif ($path === '/.well-known/security.txt' && preg_match('/^contact:/mi', $head)) {
                $this->add('info', 'exposed.security-txt', 'security.txt tersedia', 'Praktik yang baik: kontak pelaporan kerentanan dipublikasikan.', 'exposed_files');
                continue;
            }
            if ($sev) {
                $leaks++;
                $this->add($sev, 'exposed.file', "File terekspos: {$path}", $why . ' HTTP 200.', 'exposed_files');
            }
        }
        if ($leaks === 0) {
            $this->add('info', 'exposed.none', count(self::EXPOSED_PATHS) . ' path umum diperiksa, tidak ada kebocoran', 'Respons 404 atau konten tidak sesuai berkas sensitif.', 'exposed_files');
        }
    }

    // ── 12. Metode HTTP (pasif: satu OPTIONS, hanya membaca header Allow) ───

    public function httpMethods(array $t): void
    {
        $res = ($this->fetch)($t, '/', ['method' => 'OPTIONS']);
        $allow = strtoupper($res->header('Allow') . ',' . $res->header('Access-Control-Allow-Methods'));
        $risky = array_values(array_filter(['TRACE', 'TRACK', 'PUT', 'DELETE', 'CONNECT'], fn ($m) => (bool) preg_match('/(^|[\s,])' . $m . '([\s,]|$)/', $allow)));
        if ($risky) {
            $this->add(in_array('TRACE', $risky, true) || in_array('TRACK', $risky, true) ? 'medium' : 'low', 'http.methods', 'Server mengiklankan metode HTTP berisiko', 'Header Allow menyebut: ' . implode(', ', $risky) . '. Hanya header yang dibaca; metode tersebut tidak dicoba.', 'http_methods');
        }
    }

    // ── 13. Isi halaman utama (tanpa request tambahan) ──────────────────────

    public function pageContent(array $t): void
    {
        [$res, $cur] = ($this->base)($t);
        if ($res === null) {
            return;
        }
        $https = $cur['scheme'] === 'https';
        $csp = $res->header('Content-Security-Policy');
        if ($csp !== '') {
            $weak = [];
            if (preg_match("/script-src[^;]*'unsafe-inline'/i", $csp) || (!preg_match('/script-src/i', $csp) && preg_match("/default-src[^;]*'unsafe-inline'/i", $csp))) {
                $weak[] = "'unsafe-inline' pada skrip";
            }
            if (preg_match("/(script-src|default-src)[^;]*'unsafe-eval'/i", $csp)) {
                $weak[] = "'unsafe-eval'";
            }
            if (preg_match('/(script-src|default-src)[^;]*(\s\*(\s|;|$)|\shttps?:(\s|;|$))/i', $csp)) {
                $weak[] = 'sumber skrip wildcard (*, http:, https:)';
            }
            if ($weak) {
                $this->add('low', 'csp.weak', 'Content-Security-Policy ada tetapi lemah', 'Terdeteksi: ' . implode(', ', $weak) . '.', 'page_content');
            }
        }
        $dom = self::dom($res->body());
        if (!$dom) {
            return;
        }
        $host = $t['host'];
        $mixed = [];
        $noSri = [];
        foreach ($dom->getElementsByTagName('script') as $n) {
            $src = trim($n->getAttribute('src'));
            if ($src === '') {
                continue;
            }
            if ($https && stripos($src, 'http://') === 0) {
                $mixed[] = $src;
            }
            $h = parse_url(str_starts_with($src, '//') ? "https:{$src}" : $src, PHP_URL_HOST);
            if ($h && strcasecmp($h, $host) !== 0 && $n->getAttribute('integrity') === '') {
                $noSri[] = $h;
            }
        }
        foreach ($dom->getElementsByTagName('link') as $n) {
            $href = trim($n->getAttribute('href'));
            if ($https && stripos($href, 'http://') === 0) {
                $mixed[] = $href;
            }
            $h = parse_url(str_starts_with($href, '//') ? "https:{$href}" : $href, PHP_URL_HOST);
            if ($h && strcasecmp($h, $host) !== 0 && strtolower($n->getAttribute('rel')) === 'stylesheet' && $n->getAttribute('integrity') === '') {
                $noSri[] = $h;
            }
        }
        foreach ($dom->getElementsByTagName('form') as $n) {
            if ($https && stripos(trim($n->getAttribute('action')), 'http://') === 0) {
                $mixed[] = 'form action ' . trim($n->getAttribute('action'));
            }
        }
        if ($mixed) {
            $this->add('medium', 'content.mixed', 'Mixed content: halaman HTTPS memuat sumber lewat HTTP', 'Contoh: ' . implode('; ', array_slice(array_map(fn ($u) => mb_substr($u, 0, 120), array_unique($mixed)), 0, 3)), 'page_content');
        }
        if ($noSri) {
            $this->add('low', 'content.sri', 'Skrip/CSS dari domain lain tanpa Subresource Integrity', 'Tanpa atribut integrity dari: ' . implode(', ', array_slice(array_unique($noSri), 0, 5)), 'page_content');
        }
    }

    // ── util ────────────────────────────────────────────────────────────────

    private function add(string $sev, string $cat, string $title, string $evidence, string $source): void
    {
        ($this->add)($sev, $cat, $title, $evidence, $source);
    }

    private static function dom(string $html): ?\DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }
        $d = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $ok = $d->loadHTML(substr($html, 0, 500000), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $ok ? $d : null;
    }
}
