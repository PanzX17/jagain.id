<?php

namespace Tests\Feature;

use App\Jobs\RunSiteScan;
use App\Models\AuditLog;
use App\Models\SiteScan;
use App\Models\User;
use App\Services\SiteScan\SiteScanRunner;
use App\Services\SiteScan\TargetGuard;
use App\Services\SiteScan\TargetRejected;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SiteScanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // DNS palsu: tes tidak boleh memakai jaringan.
        TargetGuard::$resolver = fn (string $host) => match ($host) {
            'contoh.test.id', 'contoh.co.id' => ['93.184.216.34'],
            'rebind.contoh.id' => ['93.184.216.34', '10.0.0.5'],
            'internal.contoh.id' => ['192.168.1.10'],
            default => [],
        };
    }

    protected function tearDown(): void
    {
        TargetGuard::$resolver = null;
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::create(['name' => ucfirst($role), 'email' => "$role@test.local", 'password' => 'password123', 'role' => $role, 'status' => 'active']);
    }

    private function payload(array $over = []): array
    {
        return $over + ['domain' => 'contoh.co.id', 'scopes' => ['headers'], 'consent' => true];
    }

    public function test_only_admin_can_use_every_route(): void
    {
        $scan = SiteScan::create(['domain' => 'x', 'target_url' => 'https://x/', 'scopes' => ['headers'], 'consented_at' => now()]);
        foreach (['user'] as $role) {
            $this->actingAs($this->user($role));
            $this->getJson('/app/sitescans')->assertForbidden();
            $this->postJson('/app/sitescans', $this->payload())->assertForbidden();
            $this->getJson("/app/sitescans/{$scan->id}")->assertForbidden();
            $this->get("/app/sitescans/{$scan->id}/report")->assertForbidden();
            User::where('email', "$role@test.local")->delete();
        }
    }

    public function test_guest_cannot_use_routes(): void
    {
        $this->getJson('/app/sitescans')->assertUnauthorized();
        $this->postJson('/app/sitescans', $this->payload())->assertUnauthorized();
    }

    public function test_consent_is_enforced_by_backend(): void
    {
        Queue::fake();
        $this->actingAs($this->user('admin'));
        $this->postJson('/app/sitescans', $this->payload(['consent' => false]))->assertStatus(422);
        $this->postJson('/app/sitescans', ['domain' => 'contoh.co.id', 'scopes' => ['headers']])->assertStatus(422);
        Queue::assertNothingPushed();
        $this->assertSame(0, SiteScan::count());
    }

    public function test_valid_scan_is_queued_and_audited(): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $this->actingAs($admin);

        $this->postJson('/app/sitescans', $this->payload(['scopes' => ['headers', 'tls']]))->assertStatus(202)->assertJsonPath('data.status', 'queued');

        Queue::assertPushed(RunSiteScan::class);
        $log = AuditLog::where('action', 'sitescan.requested')->first();
        $this->assertNotNull($log);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('contoh.co.id', $log->subject);
        $this->assertSame(['headers', 'tls'], $log->meta['scopes']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedTargets')]
    public function test_private_and_invalid_targets_are_rejected(string $target): void
    {
        Queue::fake();
        $this->actingAs($this->user('admin'));
        $this->postJson('/app/sitescans', $this->payload(['domain' => $target]))->assertStatus(422)->assertJsonStructure(['message']);
        Queue::assertNothingPushed();
        $this->assertSame(0, SiteScan::count());
        $this->assertSame(1, AuditLog::where('action', 'sitescan.rejected')->count());
    }

    public static function blockedTargets(): array
    {
        return [
            'loopback' => ['http://127.0.0.1/'], 'loopback-range' => ['127.5.5.5'], 'private-10' => ['10.1.2.3'],
            'private-172' => ['172.16.0.9'], 'private-192' => ['https://192.168.0.1'], 'link-local-metadata' => ['http://169.254.169.254/latest'],
            'ipv6-loopback' => ['http://[::1]/'], 'ipv4-mapped' => ['http://[::ffff:127.0.0.1]/'], 'cgnat' => ['100.64.1.1'],
            'decimal-ip' => ['http://2130706433/'], 'hex-ip' => ['http://0x7f.0.0.1/'], 'localhost' => ['localhost'],
            'single-label' => ['intranet'], 'dot-local' => ['server.local'], 'ftp-scheme' => ['ftp://contoh.co.id'],
            'userinfo' => ['https://admin:pw@contoh.co.id'], 'bad-port' => ['https://contoh.co.id:70000'],
            'dns-to-private' => ['internal.contoh.id'], 'dns-rebind-mixed' => ['rebind.contoh.id'], 'no-dns' => ['tidak-ada.contoh.id'],
        ];
    }

    public function test_only_one_active_scan_per_admin(): void
    {
        Queue::fake();
        $this->actingAs($this->user('admin'));
        $this->postJson('/app/sitescans', $this->payload())->assertStatus(202);
        $this->postJson('/app/sitescans', $this->payload(['domain' => 'contoh.test.id']))->assertStatus(422)->assertJsonPath('status', 'error');
        $this->assertSame(1, SiteScan::count());
    }

    public function test_same_domain_cooldown_10_minutes(): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $first = SiteScan::create(['user_id' => $admin->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => ['headers'], 'status' => 'done', 'consented_at' => now()]);
        $this->postJson('/app/sitescans', $this->payload())->assertStatus(422);

        $first->forceFill(['created_at' => now()->subMinutes(11)])->save();
        $this->postJson('/app/sitescans', $this->payload())->assertStatus(202);
    }

    public function test_runner_hard_timeout_marks_scan_failed(): void
    {
        config(['sitescan.timeout' => -1]); // batas sudah lewat sebelum tahap pertama
        $admin = $this->user('admin');
        $scan = SiteScan::create(['user_id' => $admin->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => ['headers'], 'status' => 'queued', 'consented_at' => now()]);

        app(SiteScanRunner::class)->run($scan);

        $scan->refresh();
        $this->assertSame('failed', $scan->status);
        $this->assertStringContainsString('batas waktu', $scan->error);
    }

    public function test_runner_revalidates_target_inside_job(): void
    {
        $scan = SiteScan::create(['domain' => 'internal.contoh.id', 'target_url' => 'https://internal.contoh.id/', 'scopes' => ['headers'], 'status' => 'queued', 'consented_at' => now()]);
        app(SiteScanRunner::class)->run($scan);
        $this->assertSame('failed', $scan->refresh()->status);
    }

    public function test_results_persist_and_can_be_reopened_and_downloaded(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $scan = SiteScan::create([
            'user_id' => $admin->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => ['headers'], 'status' => 'done',
            'consented_at' => now(), 'summary' => ['critical' => 0, 'high' => 0, 'medium' => 1, 'low' => 0, 'info' => 0],
            'findings' => [['id' => 1, 'severity' => 'medium', 'category' => 'header.csp', 'title' => 'CSP tidak ada', 'evidence' => 'x', 'why' => 'y', 'fix' => 'z']],
        ]);
        $this->getJson("/app/sitescans/{$scan->id}")->assertOk()->assertJsonPath('data.findings.0.title', 'CSP tidak ada');
        // Bukti berasal dari situs yang dipindai: markup dan karakter kontrol tidak boleh merusak dokumen.
        $scan->update(['findings' => [['evidence' => "<script>&"] + $scan->findings[0]]]);
        $res = $this->get("/app/sitescans/{$scan->id}/report")->assertOk()->assertHeader('content-disposition');
        $this->assertStringContainsString('.docx', $res->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'docx') . '.zip';
        file_put_contents($path, $res->streamedContent());
        $xml = (new \PharData($path))['word/document.xml']->getContent();
        unlink($path);
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('CSP tidak ada', $xml);
        $this->assertStringContainsString('&lt;script&gt;&amp;', $xml);
    }

    public function test_scanning_the_same_domain_again_updates_the_same_history_row(): void
    {
        Queue::fake();
        config(['sitescan.cooldown_minutes' => 0]);
        $admin = $this->user('admin');
        $this->actingAs($admin);
        $first = SiteScan::create([
            'user_id' => $admin->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => ['headers'], 'status' => 'done',
            'consented_at' => now(), 'summary' => ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 0, 'info' => 0], 'findings' => [['id' => 1]],
        ]);

        $this->postJson('/app/sitescans', $this->payload())->assertStatus(202)->assertJsonPath('data.id', $first->id)->assertJsonPath('data.scan_count', 2);

        $this->assertSame(1, SiteScan::where('domain', 'contoh.co.id')->count(), 'tidak boleh ada baris riwayat baru');
        $row = $first->fresh();
        $this->assertSame('queued', $row->status);
        $this->assertNull($row->findings);
        $this->assertSame(2, $row->previous_summary['medium'], 'ringkasan lama disimpan untuk perbandingan');

        $this->postJson('/app/sitescans', $this->payload(['domain' => 'contoh.test.id']))->assertStatus(422); // scan aktif: satu per admin
    }

    public function test_history_is_per_account_and_survives_relogin(): void
    {
        $a = $this->user('admin');
        $b = User::create(['name' => 'B', 'email' => 'b@test.local', 'password' => 'password123', 'role' => 'admin', 'status' => 'active']);
        $mine = SiteScan::create(['user_id' => $a->id, 'domain' => 'contoh.co.id', 'target_url' => 'https://contoh.co.id/', 'scopes' => ['headers'], 'status' => 'done', 'consented_at' => now()]);
        $theirs = SiteScan::create(['user_id' => $b->id, 'domain' => 'teman.co.id', 'target_url' => 'https://teman.co.id/', 'scopes' => ['headers'], 'status' => 'done', 'consented_at' => now()]);

        $this->actingAs($a)->getJson('/app/sitescans')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.domain', 'contoh.co.id');
        $this->getJson("/app/sitescans/{$theirs->id}")->assertNotFound();
        $this->get("/app/sitescans/{$theirs->id}/report")->assertNotFound();

        $this->post('/logout');
        $this->assertGuest();
        $this->actingAs($a->fresh())->getJson("/app/sitescans/{$mine->id}")->assertOk();
    }

    public function test_target_guard_accepts_public_and_rejects_ranges(): void
    {
        $this->assertTrue(TargetGuard::isPublicIp('93.184.216.34'));
        $this->assertTrue(TargetGuard::isPublicIp('2606:2800:220:1:248:1893:25c8:1946'));
        foreach (['127.0.0.1', '10.0.0.1', '172.31.255.255', '192.168.1.1', '169.254.169.254', '0.0.0.0', '::1', 'fe80::1', 'fc00::1', '::ffff:10.0.0.1', '64:ff9b::7f00:1', '2002:7f00:1::1'] as $ip) {
            $this->assertFalse(TargetGuard::isPublicIp($ip), $ip);
        }
        $this->expectException(TargetRejected::class);
        TargetGuard::resolve('http://10.0.0.1');
    }
}
