<?php

namespace Tests\Feature;

use App\Models\ScanHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WafTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $status = 'active'): User
    {
        return tap(User::create([
            'name' => ucfirst($role),
            'email' => "$role@test.local",
            'password' => 'password123',
            'role' => $role,
            'status' => $status,
        ]), fn (User $u) => $u->forceFill(['plan_chosen_at' => now()])->save());
    }

    private function fakeModel(int $prediction, string $type = 'SQL Injection', float $confidence = 97.5): void
    {
        Http::fake(["*/predict" => Http::response([
            'prediction' => $prediction,
            'attack_type' => $prediction ? $type : 'Normal Traffic',
            'confidence_score' => $confidence,
            'inspection_time_ms' => 12.3,
        ])]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->getJson('/app/stats')->assertUnauthorized();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->user('user', 'inactive');

        $this->post('/login', ['email' => 'user@test.local', 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_dashboard_renders_only_permitted_sections(): void
    {
        $this->actingAs($this->user('user'))
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-nav="logs"', false)
            ->assertDontSee('data-nav="inspect"', false)
            ->assertDontSee('id="logs-clear"', false);

        $this->actingAs($this->user('admin'))
            ->get('/dashboard')
            ->assertSee('data-nav="inspect"', false)
            ->assertSee('id="logs-clear"', false);
    }

    public function test_scan_uses_model_decodes_input_and_stores_log(): void
    {
        $this->fakeModel(1);
        $admin = $this->user('admin');

        $res = $this->actingAs($admin)->postJson('/app/scan', ['payload' => 'admin%27%20OR%201%3D1--'])
            ->assertOk()
            ->assertJson(['action' => 'BLOCKED', 'engine' => 'model', 'attack_type' => 'SQL Injection']);

        Http::assertSent(fn ($req) => $req['payload'] === "admin' OR 1=1--");
        $this->assertDatabaseHas('scan_histories', [
            'id' => $res->json('log_id'), 'engine' => 'model', 'source' => 'dashboard', 'user_id' => $admin->id,
        ]);
    }

    public function test_scan_falls_back_to_heuristic_when_model_is_offline(): void
    {
        Http::fake(['*' => Http::response(null, 503)]);

        $this->actingAs($this->user('admin'))
            ->postJson('/app/scan', ['payload' => '<script>alert(1)</script>'])
            ->assertOk()
            ->assertJson(['engine' => 'heuristic', 'action' => 'BLOCKED', 'attack_type' => 'Cross-Site Scripting (XSS)']);
    }

    public function test_inspect_requires_some_input(): void
    {
        $this->actingAs($this->user('admin'))->postJson('/app/inspect', [])->assertStatus(422);
    }

    public function test_user_cannot_scan_or_clear_logs(): void
    {
        $auditor = $this->user('user');
        ScanHistory::create(['payload' => 'x', 'attack_type' => 'Normal Traffic', 'prediction' => 0, 'confidence' => 90, 'action' => 'ALLOWED']);

        $this->actingAs($auditor)->postJson('/app/scan', ['payload' => 'x'])->assertForbidden();
        $this->actingAs($auditor)->deleteJson('/app/logs')->assertForbidden();
        $this->assertSame(1, ScanHistory::count());
    }

    public function test_admin_can_clear_logs(): void
    {
        ScanHistory::create(['payload' => 'x', 'attack_type' => 'Normal Traffic', 'prediction' => 0, 'confidence' => 90, 'action' => 'ALLOWED']);

        $this->actingAs($this->user('admin'))->deleteJson('/app/logs')->assertOk()->assertJson(['deleted' => 1]);
        $this->assertSame(0, ScanHistory::count());
    }

    public function test_logs_filter_and_csv_export_neutralises_formulas(): void
    {
        ScanHistory::create(['payload' => '=HYPERLINK("http://evil")', 'attack_type' => 'SQL Injection', 'prediction' => 1, 'confidence' => 99, 'action' => 'BLOCKED']);
        ScanHistory::create(['payload' => 'sepatu', 'attack_type' => 'Normal Traffic', 'prediction' => 0, 'confidence' => 99, 'action' => 'ALLOWED']);
        $analyst = $this->user('admin');

        $this->actingAs($analyst)->getJson('/app/logs?action=BLOCKED')
            ->assertOk()->assertJsonPath('meta.total', 1);

        $csv = $this->actingAs($analyst)->get('/app/logs/export')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_admin_cannot_demote_self_but_can_manage_others(): void
    {
        $admin = $this->user('admin');
        $other = $this->user('user');

        $this->actingAs($admin)->patch("/app/users/{$admin->id}", ['role' => 'user', 'status' => 'active']);
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->patch("/app/users/{$other->id}", ['role' => 'user', 'status' => 'inactive']);
        $this->assertSame(['user', 'inactive'], [$other->fresh()->role, $other->fresh()->status]);

        $this->actingAs($other->fresh())->patch("/app/users/{$other->id}", ['role' => 'admin', 'status' => 'active'])->assertForbidden();
    }

    public function test_public_api_requires_key_when_configured(): void
    {
        $this->fakeModel(0);
        config(['waf.api_key' => 'secret-key']);

        $this->postJson('/api/v1/scan', ['payload' => 'hello'])->assertUnauthorized();
        $this->postJson('/api/v1/scan', ['payload' => 'hello'], ['X-API-Key' => 'secret-key'])
            ->assertOk()->assertJson(['action' => 'ALLOWED']);
        $this->assertDatabaseHas('scan_histories', ['source' => 'api']);
    }

    public function test_admin_can_manage_landing_content_and_user_cannot(): void
    {
        $tmpPath = storage_path('framework/testing/landing-cms-test.json');
        @unlink($tmpPath);
        config(['landing.storage_path' => $tmpPath]);

        try {
            $admin = $this->user('admin');
            $auditor = $this->user('user');

            // Auditor cannot access landing CMS endpoints
            $this->actingAs($auditor)->getJson('/app/landing')->assertForbidden();
            $this->actingAs($auditor)->putJson('/app/landing/contact', ['email' => 'x@y.z'])->assertForbidden();

            // Admin can update contact info
            $this->actingAs($admin)->putJson('/app/landing/contact', [
                'email' => 'soc@jagain.id',
                'location' => 'Gedung Cyber Kampus, Pekanbaru',
                'phone' => '+62 811-2233-4455',
            ])->assertOk()->assertJsonPath('contact.email', 'soc@jagain.id');

            // Admin can add a testimonial
            $tmRes = $this->actingAs($admin)->postJson('/app/landing/testimonials', [
                'name' => 'Dr. Hendra Wijaya',
                'role' => 'Kepala Puskom',
                'quote' => 'jagain.id sangat membantu menyaring trafik SQLi.',
            ])->assertOk();
            $tmId = $tmRes->json('testimonials.0.id');
            $this->assertNotEmpty($tmId);

            // Admin can add a project
            $pjRes = $this->actingAs($admin)->postJson('/app/landing/projects', [
                'name' => 'Portal SIAKAD Kampus',
                'category' => 'Sistem Akademik',
                'year' => '2026',
                'icon' => 'shield-check',
            ])->assertOk();
            $pjId = $pjRes->json('projects.0.id');
            $this->assertNotEmpty($pjId);

            // Public landing page displays updated contact, testimonial, and project
            $this->get('/')
                ->assertOk()
                ->assertSee('soc@jagain.id')
                ->assertSee('Gedung Cyber Kampus, Pekanbaru')
                ->assertSee('+62 811-2233-4455')
                ->assertSee('Dr. Hendra Wijaya')
                ->assertSee('Portal SIAKAD Kampus');

            // Admin can delete testimonial and project
            $this->actingAs($admin)->deleteJson("/app/landing/testimonials/{$tmId}")
                ->assertOk()->assertJsonCount(0, 'testimonials');
            $this->actingAs($admin)->deleteJson("/app/landing/projects/{$pjId}")
                ->assertOk()->assertJsonCount(0, 'projects');
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_dataset_upload_detects_columns_without_being_told(): void
    {
        $admin = $this->user('admin');
        $upload = fn (string $name, string $csv, array $extra = []) => $this->actingAs($admin)->post(
            '/app/datasets',
            ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $csv)] + $extra,
            ['Accept' => 'application/json'],
        );

        // Payload list only: commas and a leading quote must survive.
        $upload('payload_baru.csv', "payload\n\" or 1=1 --\nunion select a,b,c\n", ['default_label' => '1'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'payload baru')
            ->assertJsonPath('data.attack_rows', 2)
            ->assertJsonPath('data.text_column', 'payload');

        // No header at all.
        $upload('normal.csv', "halo dunia\nlaporan bulanan\n", ['default_label' => '0'])
            ->assertCreated()->assertJsonPath('data.normal_rows', 2);

        // A labelled file keeps its own columns and labels.
        $upload('campuran.csv', ",Sentence,Label\n0,<script>,1\n1,beranda,0\n", ['default_label' => '1'])
            ->assertCreated()
            ->assertJsonPath('data.text_column', 'Sentence')
            ->assertJsonPath('data.normal_rows', 1)
            ->assertJsonPath('data.attack_rows', 1);

        $upload('acak.csv', "a,b\nx,y\n", ['default_label' => '1'])->assertJsonValidationErrors('file');

        \Illuminate\Support\Facades\File::deleteDirectory(config('waf.dataset_dir'));
    }

    public function test_dataset_labels_can_be_merged_into_normal_and_attack(): void
    {
        $admin = $this->user('admin');
        $upload = fn (string $csv, array $extra = []) => $this->actingAs($admin)->post(
            '/app/datasets',
            ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('kelas.csv', $csv)] + $extra,
            ['Accept' => 'application/json'],
        );
        $csv = "url,parameter,label\n/a,nama=budi,0\n/b,q=' or 1=1,1\n/c,x=;cat /etc/passwd,3\n/d,<?php,4\n";

        $upload($csv)->assertJsonValidationErrors('file');

        $upload($csv, ['merge_labels' => '1', 'text_column' => 'parameter'])
            ->assertCreated()
            ->assertJsonPath('data.normal_rows', 1)
            ->assertJsonPath('data.attack_rows', 3)
            ->assertJsonPath('label_counts.3', 1);

        $upload("payload,attack_type\nhalo,norm\n<script>,xss\n", ['merge_labels' => '1'])
            ->assertCreated()
            ->assertJsonPath('data.normal_rows', 1)
            ->assertJsonPath('data.attack_rows', 1);

        // An id column picked as the label must not be turned into attacks.
        $ids = "payload,label\n" . implode('', array_map(fn ($i) => "teks,{$i}\n", range(1, 30)));
        $upload($ids, ['merge_labels' => '1'])->assertJsonValidationErrors('file');

        \Illuminate\Support\Facades\File::deleteDirectory(config('waf.dataset_dir'));
    }

    public function test_attack_on_login_shows_the_normal_wrong_password_message(): void
    {
        $this->user('user');
        config(['services.jagain.url' => 'https://waf.test', 'services.jagain.key' => 'swaf_test']);
        Http::fake(['waf.test/*' => Http::response(['action' => 'BLOCKED', 'decoy' => true, 'page' => 'DITOLAK'])]);

        // Isi asli yang benar sekalipun diganti, jadi yang tampil hanya pesan gagal masuk biasa.
        $this->post('/login', ['email' => 'user@test.local', 'password' => 'password123'])
            ->assertRedirect()->assertSessionHasErrors('email')->assertDontSee('DITOLAK');
        $this->assertGuest();
        // Form diisi ulang dengan ketikan asli, bukan alamat acak.
        $this->assertSame('user@test.local', session()->getOldInput('email'));
    }

    public function test_jagain_filter_blocks_strips_secrets_and_fails_open(): void
    {
        config(['services.jagain.url' => 'https://waf.test', 'services.jagain.key' => 'swaf_test']);
        Http::fake(['waf.test/*' => Http::sequence()
            ->push(['action' => 'BLOCKED', 'log_id' => 7])
            ->push(['action' => 'ALLOWED'])
            ->push('', 500)
            ->push(['action' => 'BLOCKED', 'page' => '<h1>KAMU DIBLOKIR</h1>', 'page_status' => 403])]);

        $this->get('/?q=1%27%20OR%201')->assertForbidden()->assertSee('Kode insiden: #7');

        $this->post('/login', ['email' => 'a@b.test', 'password' => 'rahasia', 'card_number' => '4111', 'nik' => '317'])
            ->assertStatus(302);
        Http::assertSent(fn ($r) => str_contains($r['body'], 'a@b.test')
            && !str_contains($r['body'], 'rahasia') && !str_contains($r['body'], '4111') && !str_contains($r['body'], '317'));

        $this->get('/?q=halo')->assertOk();

        // Plain visits are checked too, so blocked visitors are stopped; the WAF's own API never is.
        $this->get('/')->assertForbidden()->assertSee('KAMU DIBLOKIR');
        $this->getJson('/api/v1/ping?x=1');
        $this->get('/login')->assertOk();
        Http::assertSentCount(4);
    }
}
