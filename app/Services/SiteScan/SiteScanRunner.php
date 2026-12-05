<?php

namespace App\Services\SiteScan;

use App\Models\AuditLog;
use App\Models\SiteScan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Menjalankan pemindaian pasif/non-intrusif. Hanya mendeteksi dan melaporkan: tanpa exploit, brute-force,
 * DoS, atau script NSE. Dipanggil dari job antrian (tidak pernah dari request HTTP).
 */
class SiteScanRunner
{
    public const SEVERITIES = ['critical', 'high', 'medium', 'low', 'info'];

    private int $deadline = 0;
    /** @var array<int,array<string,mixed>> */
    private array $findings = [];
    /** @var array<string,string> */
    private array $versions = [];
    /** @var array<int,string> */
    private array $scopes = [];
    private string $depth = 'standar';
    private int $requests = 0;
    private ?array $baseCache = null;
    private const MAX_REQUESTS = 120;

    public function run(SiteScan $scan): void
    {
        $this->deadline = time() + (int) config('sitescan.timeout');
        $scan->update(['status' => 'running', 'started_at' => now(), 'progress' => 2, 'stage' => 'Memvalidasi target']);

        try {
            // Validasi ulang di dalam job: DNS bisa berubah sejak request diterima (anti DNS-rebinding/SSRF).
            $target = TargetGuard::resolve($scan->target_url);

            $this->scopes = $scan->scopes;
            $this->depth = (string) ($scan->depth ?: 'standar');
            $passive = $this->passive();
            $labels = [
                'headers' => 'Memeriksa header keamanan', 'cookies' => 'Memeriksa cookie & sesi', 'cors' => 'Memeriksa konfigurasi CORS', 'clickjacking' => 'Memeriksa perlindungan clickjacking',
                'open_redirect' => 'Memeriksa open redirect', 'error_verbose' => 'Memeriksa halaman error', 'csrf' => 'Memeriksa token CSRF', 'jwt' => 'Memeriksa JWT', 'login_enum' => 'Memeriksa pesan login (terbatas)', 'http_methods' => 'Memeriksa metode HTTP', 'page_content' => 'Memeriksa isi halaman',
                'tls' => 'Memeriksa TLS/SSL', 'nuclei' => 'Fingerprint & CVE publik (nuclei)', 'ports' => 'Memindai port (nmap)',
                'subdomain' => 'Mencari subdomain (pasif)', 'dns_email' => 'Memeriksa DNS & email', 'exposed_files' => 'Memeriksa file terekspos',
            ];
            $stages = array_values(array_filter(array_keys($labels), fn ($s) => in_array($s, $scan->scopes, true)));

            foreach ($stages as $i => $stage) {
                $this->assertTime();
                $scan->update(['stage' => $labels[$stage], 'progress' => 5 + (int) floor(90 * $i / max(1, count($stages)))]);
                try {
                    match ($stage) {
                        'headers' => $this->headers($target),
                        'cookies' => $passive->cookies($target),
                        'cors' => $passive->cors($target),
                        'clickjacking' => in_array('headers', $this->scopes, true) ? null : $passive->clickjacking($target), // sudah tercakup di "Header"
                        'open_redirect' => $passive->openRedirect($target),
                        'error_verbose' => $passive->errorVerbose($target),
                        'csrf' => $passive->csrf($target),
                        'jwt' => $passive->jwt($target),
                        'login_enum' => $passive->loginEnum($target),
                        'http_methods' => $passive->httpMethods($target),
                        'page_content' => $passive->pageContent($target),
                        'tls' => $this->tls($target),
                        'nuclei' => $this->nuclei($target),
                        'ports' => $this->ports($target),
                        'subdomain' => $this->subdomain($target),
                        'dns_email' => $passive->dnsEmail($target),
                        'exposed_files' => $passive->exposedFiles($target),
                    };
                } catch (TimeBudgetExceeded $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    Log::warning("SiteScan #{$scan->id} stage {$stage} failed: " . $e->getMessage());
                    $this->add('info', 'scan.error', "Tahap \"{$labels[$stage]}\" gagal dijalankan", mb_substr($e->getMessage(), 0, 300), $stage);
                }
            }

            $this->assertTime(); // tahap terakhir yang habis waktu tidak boleh dilaporkan "selesai"

            $findings = $this->finalize();
            $scan->update([
                'status' => 'done', 'stage' => 'Selesai', 'progress' => 100, 'finished_at' => now(),
                'findings' => $findings, 'summary' => $this->summary($findings), 'tool_versions' => $this->versions,
            ]);
            AuditLog::record($scan->user_id, 'sitescan.finished', $scan->domain, ['scan_id' => $scan->id, 'summary' => $this->summary($findings)], $scan->ip_address);
        } catch (\Throwable $e) {
            $this->fail($scan, $e instanceof TargetRejected || $e instanceof TimeBudgetExceeded ? $e->getMessage() : 'Pemindaian gagal: ' . mb_substr($e->getMessage(), 0, 300));
        }
    }

    public function fail(SiteScan $scan, string $message): void
    {
        $findings = $this->finalize();
        $scan->update([
            'status' => 'failed', 'stage' => 'Gagal', 'finished_at' => now(), 'error' => $message,
            'findings' => $findings, 'summary' => $this->summary($findings), 'tool_versions' => $this->versions,
        ]);
        AuditLog::record($scan->user_id, 'sitescan.failed', $scan->domain, ['scan_id' => $scan->id, 'error' => $message], $scan->ip_address);
    }

    // ── tahap 1: header & konfigurasi ────────────────────────────────────────

    private function headers(array $target): void
    {
        [$res, $current] = $this->loadBase($target);
        $firstScheme = $target['scheme'];
        if ($res === null) {
            return;
        }

        $h = fn (string $n) => $res->header($n);
        $https = $current['scheme'] === 'https';

        if ($firstScheme === 'http' && !$https) {
            $this->add('medium', 'http.no-https-redirect', 'HTTP tidak dialihkan ke HTTPS', "GET {$target['url']} → HTTP {$res->status()} tanpa redirect ke https://", 'headers');
        }
        if ($h('Content-Security-Policy') === '') {
            $this->add('medium', 'header.csp', 'Header Content-Security-Policy tidak ada', 'Header tidak ditemukan pada respons.', 'headers');
        }
        if ($https && $h('Strict-Transport-Security') === '') {
            $this->add('medium', 'header.hsts', 'Header Strict-Transport-Security (HSTS) tidak ada', 'Header tidak ditemukan pada respons HTTPS.', 'headers');
        }
        if (strtolower($h('X-Content-Type-Options')) !== 'nosniff') {
            $this->add('low', 'header.nosniff', 'X-Content-Type-Options: nosniff tidak ada', 'Nilai: ' . ($h('X-Content-Type-Options') ?: '(kosong)'), 'headers');
        }
        if ($h('X-Frame-Options') === '' && !preg_match('/frame-ancestors/i', $h('Content-Security-Policy'))) {
            $this->add('low', 'header.framing', 'Tidak ada perlindungan clickjacking', 'Tidak ada X-Frame-Options maupun CSP frame-ancestors.', 'headers');
        }
        if ($h('Referrer-Policy') === '') {
            $this->add('low', 'header.referrer', 'Header Referrer-Policy tidak ada', 'Header tidak ditemukan pada respons.', 'headers');
        }
        foreach (['Server', 'X-Powered-By'] as $name) {
            if (preg_match('/\d+\.\d+/', $h($name))) {
                $this->add('low', 'header.disclosure', "Header {$name} membuka versi perangkat lunak", "{$name}: " . mb_substr($h($name), 0, 120), 'headers');
            }
        }
        foreach (in_array('cookies', $this->scopes, true) ? [] : $res->toPsrResponse()->getHeader('Set-Cookie') as $cookie) {
            $missing = [];
            if ($https && !preg_match('/;\s*secure/i', $cookie)) {
                $missing[] = 'Secure';
            }
            if (!preg_match('/;\s*httponly/i', $cookie)) {
                $missing[] = 'HttpOnly';
            }
            if (!preg_match('/;\s*samesite/i', $cookie)) {
                $missing[] = 'SameSite';
            }
            if ($missing) {
                $this->add('low', 'header.cookie', 'Cookie "' . mb_substr(strtok($cookie, '=') ?: '?', 0, 60) . '" tanpa atribut ' . implode('/', $missing), 'Nama cookie saja yang dicatat; nilainya tidak disimpan.', 'headers');
            }
        }
    }

    /**
     * Memuat halaman utama (di-cache), mengikuti maksimal N redirect pada host yang sama dan memvalidasi ulang
     * tiap redirect lewat guard SSRF.
     *
     * @return array{0:\Illuminate\Http\Client\Response|null,1:array}
     */
    private function loadBase(array $target): array
    {
        if ($this->baseCache) {
            return $this->baseCache;
        }
        $current = $target;
        $res = null;
        for ($i = 0; $i <= (int) config('sitescan.max_redirects'); $i++) {
            $res = $this->fetch($current, parse_url($current['url'], PHP_URL_PATH) ?: '/');
            $loc = $res->header('Location');
            if (!in_array($res->status(), [301, 302, 303, 307, 308], true) || $loc === '') {
                break;
            }
            $resolved = TargetGuard::resolve($this->absolute($current['url'], $loc)); // redirect ke IP privat → TargetRejected
            if ($resolved['host'] !== $target['host']) {
                $this->add('info', 'scan.error', 'Redirect ke host lain tidak diikuti', "Dialihkan ke {$resolved['host']}; hanya host yang diizinkan admin yang diperiksa.", 'headers');
                break;
            }
            $current = $resolved;
        }

        return $this->baseCache = [$res, $current];
    }

    /**
     * Satu-satunya pintu HTTP ke target: IP di-pin ke hasil guard, tanpa redirect otomatis, ada batas total request per scan.
     *
     * @param  array{method?:string,headers?:array<string,string>,form?:array,stream?:bool}  $opt
     */
    private function fetch(array $t, string $path = '/', array $opt = []): \Illuminate\Http\Client\Response
    {
        if (++$this->requests > self::MAX_REQUESTS) {
            throw new \RuntimeException('Batas ' . self::MAX_REQUESTS . ' request ke target per scan tercapai.');
        }
        $this->assertTime();
        $opts = ['allow_redirects' => false, 'verify' => true];
        if (!empty($opt['stream'])) {
            $opts['stream'] = true; // body dibaca sebagian saja (cek file terekspos)
        }
        if (filter_var($t['host'], FILTER_VALIDATE_IP) === false) {
            // Pin koneksi ke IP yang sudah divalidasi guard (anti DNS-rebinding).
            $opts['curl'] = [CURLOPT_RESOLVE => ["{$t['host']}:{$t['port']}:{$t['ips'][0]}"]];
        }
        $default = $t['scheme'] === 'https' ? 443 : 80;
        $hostForUrl = str_contains($t['host'], ':') ? "[{$t['host']}]" : $t['host'];
        $url = "{$t['scheme']}://{$hostForUrl}" . ($t['port'] !== $default ? ":{$t['port']}" : '') . (str_starts_with($path, '/') ? $path : '/' . $path);

        $req = Http::withOptions($opts)
            ->timeout(min((int) config('sitescan.http_timeout'), max(1, $this->remaining())))
            ->withUserAgent('jagain.id-SiteCheck/1.0 (+pemindaian atas izin pemilik)')
            ->withHeaders($opt['headers'] ?? []);
        if (($opt['method'] ?? 'GET') === 'POST') {
            return $req->asForm()->post($url, $opt['form'] ?? []);
        }
        if (($opt['method'] ?? 'GET') === 'OPTIONS') {
            return $req->send('OPTIONS', $url); // hanya membaca header Allow, tidak mengubah apa pun
        }

        return $req->get($url);
    }

    private function passive(): PassiveChecks
    {
        return new PassiveChecks(
            fn (...$a) => $this->add(...$a),
            fn (array $t, string $path = '/', array $opt = []) => $this->fetch($t, $path, $opt),
            fn (array $t) => $this->loadBase($t),
            $this->depth,
        );
    }

    private function subdomain(array $t): void
    {
        if (filter_var($t['host'], FILTER_VALIDATE_IP)) {
            $this->add('info', 'scan.skipped', 'Subdomain dilewati', 'Target berupa alamat IP.', 'subdomain');

            return;
        }
        $bin = ProcessRunner::find(config('sitescan.tools.subfinder.bin'));
        if (!$bin) {
            $this->add('info', 'scan.skipped', 'Pencarian subdomain dilewati: subfinder tidak terpasang', 'Atur SITESCAN_SUBFINDER_BIN di .env.', 'subdomain');

            return;
        }
        $this->versions['subfinder'] = ProcessRunner::version($bin, '-version');
        // Mode pasif saja (sumber publik seperti certificate transparency); tidak ada brute-force DNS.
        $r = ProcessRunner::run([$bin, '-d', $t['host'], '-passive', '-silent', '-timeout', '20', '-max-time', '3'], $this->toolTimeout('subfinder'));
        $subs = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $r['out'])), fn ($h) => preg_match('/^[a-z0-9.\-]+$/i', $h))));
        if (!$subs) {
            $this->add('info', 'subdomain.list', 'Tidak ada subdomain ditemukan', 'subfinder (mode pasif) tidak menemukan subdomain untuk ' . $t['host'] . '.', 'subdomain');

            return;
        }
        $this->add('info', 'subdomain.list', count($subs) . ' subdomain ditemukan (pasif)', implode(', ', array_slice($subs, 0, 100)) . (count($subs) > 100 ? ' …' : ''), 'subdomain');
    }

    private function absolute(string $base, string $loc): string
    {
        if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $loc)) {
            return $loc;
        }
        $p = parse_url($base);
        $origin = "{$p['scheme']}://{$p['host']}" . (isset($p['port']) ? ":{$p['port']}" : '');

        return str_starts_with($loc, '/') ? $origin . $loc : $origin . '/' . ltrim($loc, '/');
    }

    // ── tahap 2: TLS ────────────────────────────────────────────────────────

    private function tls(array $t): void
    {
        if ($t['scheme'] !== 'https') {
            $this->add('info', 'scan.skipped', 'Pemeriksaan TLS dilewati', 'Target memakai http://, tidak ada TLS untuk diperiksa.', 'tls');

            return;
        }
        $sslyze = ProcessRunner::find(config('sitescan.tools.sslyze.bin'));
        if ($sslyze) {
            $this->versions['sslyze'] = 'terpasang (versi dibaca dari hasil)'; // sslyze tidak punya flag --version
            $file = tempnam(sys_get_temp_dir(), 'ssl');
            try {
                $r = ProcessRunner::run([$sslyze, '--json_out=' . $file, "{$t['host']}{{$t['ips'][0]}}:{$t['port']}"], $this->toolTimeout('sslyze'));
                $this->parseSslyze((string) @file_get_contents($file), $r);
            } finally {
                @unlink($file);
            }

            return;
        }
        $testssl = ProcessRunner::find(config('sitescan.tools.testssl.bin'));
        if ($testssl) {
            $this->versions['testssl.sh'] = ProcessRunner::version($testssl);
            $file = tempnam(sys_get_temp_dir(), 'tls');
            @unlink($file); // testssl menolak menimpa file yang sudah ada
            try {
                ProcessRunner::run([$testssl, '--jsonfile', $file, '--warnings', 'off', '--color', '0', '--quiet', '--ip', $t['ips'][0], "{$t['host']}:{$t['port']}"], $this->toolTimeout('testssl'));
                $this->parseTestssl((string) @file_get_contents($file));
            } finally {
                @unlink($file);
            }

            return;
        }
        $this->add('info', 'scan.skipped', 'Pemeriksaan TLS dilewati: sslyze/testssl.sh tidak terpasang', 'Atur SITESCAN_SSLYZE_BIN atau SITESCAN_TESTSSL_BIN di .env.', 'tls');
    }

    private function parseSslyze(string $json, array $run): void
    {
        $d = json_decode($json, true);
        if (is_string($v = data_get($d, 'sslyze_version'))) {
            $this->versions['sslyze'] = mb_substr($v, 0, 40);
        }
        $res = data_get($d, 'server_scan_results.0');
        if (!$res) {
            $this->add('info', 'scan.error', 'sslyze tidak menghasilkan data', 'Exit ' . ($run['exit'] ?? '?') . ': ' . mb_substr(trim($run['err'] . ' ' . $run['out']), 0, 250), 'tls');

            return;
        }
        if (data_get($res, 'connectivity_status') && data_get($res, 'connectivity_status') !== 'COMPLETED') {
            $this->add('medium', 'tls.certificate', 'Koneksi TLS gagal', 'sslyze: ' . (string) data_get($res, 'connectivity_error_trace', 'koneksi gagal'), 'tls');

            return;
        }
        $scan = data_get($res, 'scan_result', []);
        foreach (['ssl_2_0_cipher_suites' => 'SSL 2.0', 'ssl_3_0_cipher_suites' => 'SSL 3.0', 'tls_1_0_cipher_suites' => 'TLS 1.0', 'tls_1_1_cipher_suites' => 'TLS 1.1'] as $key => $label) {
            $n = count(data_get($scan, "{$key}.result.accepted_cipher_suites", []) ?? []);
            if ($n > 0) {
                $this->add(in_array($label, ['SSL 2.0', 'SSL 3.0'], true) ? 'high' : 'medium', 'tls.legacy-protocol', "Protokol usang {$label} diterima server", "{$n} cipher suite diterima pada {$label}.", 'tls');
            }
        }
        foreach (data_get($scan, 'certificate_info.result.certificate_deployments', []) ?? [] as $dep) {
            foreach (data_get($dep, 'path_validation_results', []) ?? [] as $pv) {
                if (data_get($pv, 'was_validation_successful') === false) {
                    $this->add('high', 'tls.certificate', 'Rantai sertifikat tidak tepercaya', 'Validasi terhadap trust store "' . (string) data_get($pv, 'trust_store.name', '?') . '" gagal: ' . (string) data_get($pv, 'validation_error', '?'), 'tls');
                    break 2;
                }
            }
            $end = data_get($dep, 'received_certificate_chain.0.not_valid_after');
            if ($end && ($ts = strtotime((string) $end)) !== false) {
                if ($ts < time()) {
                    $this->add('critical', 'tls.certificate', 'Sertifikat telah kedaluwarsa', "Berlaku sampai {$end}.", 'tls');
                } elseif ($ts < time() + 14 * 86400) {
                    $this->add('medium', 'tls.certificate', 'Sertifikat segera kedaluwarsa (<14 hari)', "Berlaku sampai {$end}.", 'tls');
                }
            }
        }
        if (data_get($scan, 'heartbleed.result.is_vulnerable_to_heartbleed') === true) {
            $this->add('critical', 'tls.vulnerability', 'Rentan Heartbleed', 'sslyze melaporkan is_vulnerable_to_heartbleed=true.', 'tls');
        }
        if (data_get($scan, 'openssl_ccs_injection.result.is_vulnerable_to_ccs_injection') === true) {
            $this->add('high', 'tls.vulnerability', 'Rentan OpenSSL CCS Injection', 'sslyze melaporkan is_vulnerable_to_ccs_injection=true.', 'tls');
        }
    }

    private function parseTestssl(string $json): void
    {
        $rows = json_decode($json, true);
        if (!is_array($rows)) {
            $this->add('info', 'scan.error', 'testssl.sh tidak menghasilkan data JSON', 'File hasil kosong atau tidak valid.', 'tls');

            return;
        }
        $map = ['CRITICAL' => 'critical', 'HIGH' => 'high', 'MEDIUM' => 'medium', 'LOW' => 'low', 'WARN' => 'low'];
        foreach ($rows as $r) {
            $sev = $map[strtoupper((string) ($r['severity'] ?? ''))] ?? null;
            if (!$sev) {
                continue;
            }
            $id = (string) ($r['id'] ?? '');
            $cat = preg_match('/^(SSLv|TLS1(_1)?$)/', $id) ? 'tls.legacy-protocol' : (preg_match('/^cert/i', $id) ? 'tls.certificate' : (preg_match('/heartbleed|ccs|ticketbleed|robot|crime|breach|poodle|sweet32|freak|drown|logjam|beast|lucky13|fallback|renego/i', $id) ? 'tls.vulnerability' : 'tls.config'));
            $this->add($sev, $cat, 'testssl: ' . mb_substr($id, 0, 80), mb_substr((string) ($r['finding'] ?? ''), 0, 300), 'tls');
        }
    }

    // ── tahap 3: nuclei ─────────────────────────────────────────────────────

    private function nuclei(array $t): void
    {
        $bin = ProcessRunner::find(config('sitescan.tools.nuclei.bin'));
        if (!$bin) {
            $this->add('info', 'scan.skipped', 'Pemeriksaan nuclei dilewati: nuclei tidak terpasang', 'Atur SITESCAN_NUCLEI_BIN di .env.', 'nuclei');

            return;
        }
        $this->versions['nuclei'] = ProcessRunner::version($bin, '-version');
        $templates = array_filter(array_map('trim', explode(',', (string) (config('sitescan.tools.nuclei.templates') ?: 'http/exposures,http/technologies,http/cves'))));
        $cmd = [$bin, '-u', $t['url'], '-jsonl', '-silent', '-no-color', '-duc', '-ni',
            '-rate-limit', (string) config('sitescan.tools.nuclei.rate_limit'), '-c', '5', '-timeout', '10', '-retries', '1',
            '-etags', 'intrusive,dos,fuzz,bruteforce,dast'];
        foreach ($templates as $tpl) {
            array_push($cmd, '-t', $tpl);
        }
        $r = ProcessRunner::run($cmd, $this->toolTimeout('nuclei'));
        $map = ['critical' => 'critical', 'high' => 'high', 'medium' => 'medium', 'low' => 'low', 'info' => 'info', 'unknown' => 'info'];
        $n = 0;
        foreach (preg_split('/\R/', $r['out']) as $line) {
            $j = json_decode($line, true);
            if (!is_array($j) || $n >= 200) {
                continue;
            }
            $n++;
            $sev = $map[strtolower((string) data_get($j, 'info.severity', 'info'))] ?? 'info';
            $this->add($sev, 'nuclei', 'nuclei: ' . mb_substr((string) data_get($j, 'info.name', $j['template-id'] ?? '?'), 0, 120),
                'template ' . mb_substr((string) ($j['template-id'] ?? '?'), 0, 80) . ' cocok pada ' . mb_substr((string) ($j['matched-at'] ?? ''), 0, 200), 'nuclei');
        }
        if ($n === 0 && ($r['exit'] ?? 0) !== 0) {
            $this->add('info', 'scan.error', 'nuclei berakhir dengan galat', 'Exit ' . $r['exit'] . ': ' . mb_substr(trim($r['err']), 0, 250), 'nuclei');
        }
    }

    // ── tahap 4: port (opsional) ────────────────────────────────────────────

    private function ports(array $t): void
    {
        $bin = ProcessRunner::find(config('sitescan.tools.nmap.bin'));
        if (!$bin) {
            $this->add('info', 'scan.skipped', 'Pemindaian port dilewati: nmap tidak terpasang', 'Atur SITESCAN_NMAP_BIN di .env.', 'ports');

            return;
        }
        $this->versions['nmap'] = ProcessRunner::version($bin);
        // Tanpa -A dan tanpa --script: hanya deteksi versi layanan pada 100 port teratas, ke IP yang sudah divalidasi.
        $r = ProcessRunner::run([$bin, '-sV', '--top-ports', '100', '-T3', '-Pn', '-oX', '-', $t['ips'][0]], $this->toolTimeout('nmap'));
        $xml = @simplexml_load_string($r['out'], 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if (!$xml) {
            $this->add('info', 'scan.error', 'nmap tidak menghasilkan XML valid', 'Exit ' . ($r['exit'] ?? '?') . ': ' . mb_substr(trim($r['err']), 0, 250), 'ports');

            return;
        }
        $sensitive = [21 => 'FTP', 23 => 'Telnet', 135 => 'MS-RPC', 139 => 'NetBIOS', 445 => 'SMB', 1433 => 'MSSQL', 3306 => 'MySQL', 3389 => 'RDP', 5432 => 'PostgreSQL', 5900 => 'VNC', 6379 => 'Redis', 9200 => 'Elasticsearch', 11211 => 'Memcached', 27017 => 'MongoDB'];
        foreach ($xml->host->ports->port ?? [] as $p) {
            if ((string) $p->state['state'] !== 'open') {
                continue;
            }
            $port = (int) $p['portid'];
            $svc = trim(((string) $p->service['name']) . ' ' . ((string) $p->service['product']) . ' ' . ((string) $p->service['version']));
            $title = "Port {$port}/" . (string) $p['protocol'] . ' terbuka' . ($svc !== '' ? " ({$svc})" : '');
            if (isset($sensitive[$port])) {
                $this->add('high', 'port.sensitive', $title . ' — layanan ' . $sensitive[$port] . ' sebaiknya tidak publik', 'nmap -sV melaporkan state=open.', 'ports');
            } else {
                $this->add('info', 'port.open', $title, 'nmap -sV melaporkan state=open.', 'ports');
            }
        }
    }

    // ── util ────────────────────────────────────────────────────────────────

    private function add(string $severity, string $category, string $title, string $evidence, string $source): void
    {
        $this->findings[] = ['severity' => $severity, 'category' => $category, 'title' => $title, 'evidence' => $evidence, 'source' => $source];
    }

    /** Beri id, urutkan menurut severity, dan tempel penjelasan & saran statis. */
    private function finalize(): array
    {
        $order = array_flip(self::SEVERITIES);
        usort($this->findings, fn ($a, $b) => $order[$a['severity']] <=> $order[$b['severity']]);
        foreach ($this->findings as $i => &$f) {
            $f = ['id' => $i + 1] + $f + Advice::for($f['category']) + ['advice_source' => 'static'];
        }

        return $this->findings;
    }

    private function summary(array $findings): array
    {
        $s = array_fill_keys(self::SEVERITIES, 0);
        foreach ($findings as $f) {
            $s[$f['severity']]++;
        }

        return $s;
    }

    private function remaining(): int
    {
        return $this->deadline - time();
    }

    private function assertTime(): void
    {
        if ($this->remaining() <= 0) {
            throw new TimeBudgetExceeded('Pemindaian dihentikan: melewati batas waktu ' . (int) config('sitescan.timeout') . ' detik.');
        }
    }

    private function toolTimeout(string $tool): int
    {
        $this->assertTime();

        return max(1, min((int) config("sitescan.tools.{$tool}.timeout"), $this->remaining()));
    }
}
