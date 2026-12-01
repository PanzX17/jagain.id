<?php

namespace Tests\Feature;

use App\Models\SiteScan;
use App\Models\User;
use App\Services\SiteScan\LoginProbe;
use App\Services\SiteScan\PassiveChecks;
use App\Services\SiteScan\SiteScanRunner;
use App\Services\SiteScan\TargetGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiteScanPassiveTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int,int> */
    private array $pauses = [];

    protected function setUp(): void
    {
        parent::setUp();
        TargetGuard::$resolver = fn (string $h) => ['93.184.216.34'];
        $this->pauses = [];
        PassiveChecks::$sleeper = function (int $s) { $this->pauses[] = $s; };
        PassiveChecks::$txtResolver = fn () => [];
        Cache::flush();
    }

    protected function tearDown(): void
    {
        TargetGuard::$resolver = null;
        PassiveChecks::$sleeper = null;
        PassiveChecks::$txtResolver = null;
        parent::tearDown();
    }

    private function scan(array $scopes, string $depth = 'standar'): SiteScan
    {
        $u = User::create(['name' => 'A', 'email' => 'a' . uniqid() . '@t.local', 'password' => 'password123', 'role' => 'admin', 'status' => 'active']);
        $scan = SiteScan::create(['user_id' => $u->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => $scopes, 'depth' => $depth, 'status' => 'queued', 'consented_at' => now()]);
        app(SiteScanRunner::class)->run($scan);

        return $scan->refresh();
    }

    private function cats(SiteScan $s): array
    {
        return array_column($s->findings ?? [], 'severity', 'category');
    }

    private function sent(?string $method = null): int
    {
        return Http::recorded(fn (Request $r) => $method === null || $r->method() === $method)->count();
    }

    public function test_login_probe_never_sends_more_than_two_even_if_called_repeatedly(): void
    {
        $posts = 0;
        $probe = new LoginProbe(function (array $f) use (&$posts) { $posts++; return ['status' => 200, 'text' => 'x', 'ms' => 1]; });
        $this->assertNotNull($probe->run('u', 'p', ['_token' => 't']));
        for ($i = 0; $i < 5; $i++) {
            $this->assertNull($probe->run('u', 'p', []));
        }
        $this->assertSame(2, $posts);
        $this->assertSame(2, $probe->sent());
        $this->assertSame([3], $this->pauses, 'jeda 3 detik di antara percobaan 1 dan 2');
    }

    public function test_login_enum_sends_exactly_two_posts_with_fake_credentials_and_only_in_thorough_depth(): void
    {
        $form = '<form method="POST" action="/login"><input type="hidden" name="_token" value="abc"><input type="email" name="email"><input type="password" name="password"></form>';
        Http::fake(function (Request $r) use ($form) {
            if ($r->method() === 'POST') {
                return Http::response(str_contains((string) $r->body(), 'cekusername') ? 'Pengguna tidak ditemukan.' : 'Email wajib diisi.', 422);
            }

            return Http::response($r->url() === 'https://contoh.co.id/login' ? $form : '<html></html>', 200);
        });

        $this->scan(['login_enum'], 'standar');
        $this->assertSame(0, $this->sent('POST'), 'kedalaman Standar tidak boleh mengirim login');

        $s = $this->scan(['login_enum'], 'menyeluruh');
        $this->assertSame(2, $this->sent('POST'));
        $this->assertSame('low', $this->cats($s)['login.enum'] ?? null);
        $posts = Http::recorded(fn (Request $r) => $r->method() === 'POST');
        $bodies = $posts->map(fn ($p) => (string) $p[0]->body())->implode('|');
        $this->assertStringContainsString('cekusername_tidakada_9f3x', $bodies);
        $this->assertStringContainsString('bukan-password-nyata-0000', $bodies);

        $this->scan(['login_enum'], 'menyeluruh'); // diulang: dibatasi 1x per jam per domain
        $this->assertSame(2, $this->sent('POST'), 'scan ulang tidak menambah percobaan login');
    }

    public function test_cors_and_cookie_findings(): void
    {
        Http::fake(fn (Request $r) => Http::response('<html></html>', 200, [
            'Access-Control-Allow-Origin' => $r->header('Origin')[0] ?? '*',
            'Access-Control-Allow-Credentials' => 'true',
            'Set-Cookie' => 'PHPSESSID=abc; path=/',
        ]));
        $s = $this->scan(['cors', 'cookies']);
        $c = $this->cats($s);
        $this->assertSame('high', $c['cors.misconfig'] ?? null);
        $this->assertSame('medium', $c['cookie.session'] ?? null);
    }

    public function test_clickjacking_is_not_duplicated_when_headers_scope_selected(): void
    {
        Http::fake(fn () => Http::response('<html></html>', 200));
        $both = $this->scan(['headers', 'clickjacking']);
        $n = count(array_filter($both->findings, fn ($f) => $f['category'] === 'header.framing'));
        $this->assertSame(1, $n);
        $alone = $this->scan(['clickjacking']);
        $this->assertArrayHasKey('header.framing', $this->cats($alone));
    }

    public function test_open_redirect_is_detected_with_at_most_five_requests_and_is_never_followed(): void
    {
        $links = '';
        foreach (['next', 'redirect', 'return', 'url', 'continue', 'goto', 'dest'] as $i => $p) {
            $links .= "<a href=\"/p{$i}?{$p}=/home\">x</a>";
        }
        Http::fake(function (Request $r) use ($links) {
            if (str_contains($r->url(), 'example-safe-check.invalid')) {
                return Http::response('', 302, ['Location' => 'https://example-safe-check.invalid/x']);
            }

            return Http::response("<html>{$links}</html>", 200);
        });
        $s = $this->scan(['open_redirect']);
        $this->assertSame('medium', $this->cats($s)['redirect.open'] ?? null);
        $probes = Http::recorded(fn (Request $r) => str_contains($r->url(), 'example-safe-check.invalid'))->count();
        $this->assertSame(5, $probes);
        $this->assertSame(0, Http::recorded(fn (Request $r) => str_starts_with($r->url(), 'https://example-safe-check.invalid'))->count(), 'redirect tidak boleh diikuti');
    }

    public function test_exposed_files_checks_six_paths_sequentially_and_flags_env_leak(): void
    {
        Http::fake(fn (Request $r) => str_ends_with($r->url(), '/.env')
            ? Http::response("APP_KEY=base64:xxxx\nDB_PASSWORD=S3cr3tValue99\n", 200, ['Content-Type' => 'text/plain'])
            : Http::response('Not found', 404));
        $s = $this->scan(['exposed_files']);
        $this->assertSame('critical', $this->cats($s)['exposed.file'] ?? null);
        $this->assertSame(6, $this->sent());
        $this->assertSame([1, 1, 1, 1, 1], $this->pauses, 'jeda 1 detik antar request');
        $this->assertStringNotContainsString('S3cr3tValue99', json_encode($s->findings), 'nilai rahasia tidak boleh disimpan');
    }

    public function test_dns_email_and_error_verbose_and_csrf_and_jwt(): void
    {
        $hdr = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=');
        $tok = "{$hdr}.eyJzdWIiOiIxIn0.";
        Http::fake(function (Request $r) use ($tok) {
            if (str_contains($r->url(), '__cek-404')) {
                return Http::response('Whoops! Stack trace: #0 /var/www/app/x.php(12)', 404);
            }

            return Http::response('<html><form method="post" action="/komentar"><input name="isi"></form>' . $tok . '</html>', 200);
        });
        $s = $this->scan(['dns_email', 'error_verbose', 'csrf', 'jwt']);
        $c = $this->cats($s);
        $this->assertSame('low', $c['dns.dmarc'] ?? null);
        $this->assertSame('low', $c['error.verbose'] ?? null);
        $this->assertSame('medium', $c['csrf.missing'] ?? null);
        $this->assertSame('critical', $c['jwt.alg-none'] ?? null);
        $this->assertStringNotContainsString('eyJ', json_encode($s->findings), 'token tidak disimpan');
    }

    public function test_login_enum_requires_thorough_depth_in_api(): void
    {
        $admin = User::create(['name' => 'Ad', 'email' => 'ad@t.local', 'password' => 'password123', 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin)->postJson('/app/sitescans', ['domain' => 'contoh.co.id', 'scopes' => ['login_enum'], 'depth' => 'standar', 'consent' => true])->assertStatus(422);
    }

    public function test_every_new_scope_is_grouped_in_ui_and_known_to_backend(): void
    {
        $grouped = array_merge(...array_values(SiteScan::GROUPS));
        $this->assertEqualsCanonicalizing(array_keys(SiteScan::SCOPES), $grouped);
    }
}
