<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Dataset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DatasetAndIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        File::cleanDirectory(config('waf.dataset_dir'));
        Dataset::query()->delete();
    }

    private function user(string $role): User
    {
        return tap(User::create(['name' => $role, 'email' => "$role@test.local", 'password' => 'password123', 'role' => $role, 'status' => 'active']), fn (User $u) => $u->forceFill(['plan_chosen_at' => now()])->save());
    }

    private function csv(string $content, string $name = 'cmd.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function upload(User $user, string $content, array $extra = [])
    {
        return $this->actingAs($user)->post('/app/datasets', $extra + [
            'file' => $this->csv($content),
            'name' => 'Command Injection',
            'category' => 'Command Injection',
            'text_column' => 'payload',
            'label_column' => 'label',
            'enabled' => '1',
        ], ['Accept' => 'application/json']);
    }

    public function test_admin_uploads_dataset_and_manifest_is_updated(): void
    {
        $res = $this->upload($this->user('admin'), "\xEF\xBB\xBFpayload,label\n\"ls; cat /etc/passwd\",1\n\"&& whoami\",1\nlaporan bulan ini,0\n,1\n")
            ->assertCreated()
            ->assertJsonPath('data.attack_rows', 2)
            ->assertJsonPath('data.normal_rows', 1)
            ->assertJsonPath('data.empty_rows', 1);

        $dataset = Dataset::findOrFail($res->json('data.id'));
        $this->assertFileExists($dataset->path());

        $manifest = json_decode(File::get(config('waf.dataset_manifest')), true);
        $this->assertSame($dataset->filename, $manifest['datasets'][0]['file']);
        $this->assertSame('payload', $manifest['datasets'][0]['text_column']);
    }

    public function test_invalid_files_are_rejected_with_a_clear_message(): void
    {
        $admin = $this->user('admin');

        $this->upload($admin, "payload,label\nabc,2\n")->assertStatus(422)
            ->assertJsonFragment(['file' => ['Label harus 0 (normal) atau 1 (serangan). Nilai tidak valid di baris 2 ("2"). Bila itu jenis serangan, centang "Label selain normal dianggap serangan".']]);
        $this->upload($admin, "payload;label\nabc;1\n")->assertStatus(422);
        $this->upload($admin, "text,label\nabc,1\n")->assertStatus(422); // column "payload" missing
        $this->assertSame(0, Dataset::count());
    }

    public function test_disable_edit_and_delete_dataset(): void
    {
        $admin = $this->user('admin');
        $id = $this->upload($admin, "payload,label\nx,1\ny,0\n")->json('data.id');
        $dataset = Dataset::find($id);

        $this->actingAs($admin)->post("/app/datasets/$id", [
            'name' => 'Renamed', 'text_column' => 'payload', 'label_column' => 'label', 'enabled' => '0',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.enabled', false);

        $manifest = json_decode(File::get(config('waf.dataset_manifest')), true);
        $this->assertSame([], $manifest['datasets']);

        $this->actingAs($admin)->deleteJson("/app/datasets/$id")->assertOk();
        $this->assertFileDoesNotExist($dataset->path());
        $this->assertDatabaseMissing('datasets', ['id' => $id]);
    }

    public function test_preview_and_permissions(): void
    {
        $id = $this->upload($this->user('admin'), "payload,label\nhello,0\n<script>,1\n")->json('data.id');

        $this->actingAs(User::where('role', 'admin')->first())->getJson("/app/datasets/$id/preview")
            ->assertOk()->assertJsonPath('data.1.text', '<script>');
        $this->actingAs($this->user('user'))->deleteJson("/app/datasets/$id")->assertForbidden();
        $this->actingAs(User::where('role', 'user')->first())->getJson('/app/datasets')->assertForbidden();
    }

    public function test_model_ai_group_has_separate_evaluation_and_dataset_views(): void
    {
        $html = $this->actingAs($this->user('admin'))->get('/dashboard')->assertOk()->getContent();

        $group = substr($html, strpos($html, 'data-nav-group="model-ai"'));
        $group = substr($group, 0, strpos($group, '</ul>'));
        $this->assertStringContainsString('data-nav="model"', $group);
        $this->assertStringContainsString('data-nav="datasets"', $group);
        $this->assertStringContainsString('data-view="datasets"', $html);

        // The dataset view is no longer nested in the evaluation view.
        $model = substr($html, strpos($html, 'data-view="model"'));
        $model = substr($model, 0, strpos($model, '</section>'));
        $this->assertStringNotContainsString('data-datasets', $model);

        // Plain users see neither the evaluation nor the dataset view.
        $this->actingAs($this->user('user'))->get('/dashboard')
            ->assertDontSee('data-view="model"', false)
            ->assertDontSee('data-nav="datasets"', false)
            ->assertDontSee('data-datasets', false);
    }

    public function test_connect_website_group_replaces_the_integration_menu(): void
    {
        $html = $this->actingAs($this->user('admin'))->get('/dashboard')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-nav="docs"', $html);
        $this->assertStringNotContainsString('data-view="docs"', $html);
        $group = substr($html, strpos($html, 'data-nav-group="sites"'));
        $group = substr($group, 0, strpos($group, '</ul>'));
        foreach (['sites-keys', 'sites-guide', 'sites-reference'] as $id) {
            $this->assertStringContainsString("data-nav=\"$id\"", $group);
            $this->assertStringContainsString("data-view=\"$id\"", $html);
        }
        // The key form lives in its own view.
        $keys = substr($html, strpos($html, 'data-view="sites-keys"'));
        $keys = substr($keys, 0, strpos($keys, '</section>'));
        $this->assertStringContainsString('id="client-form"', $keys);
    }

    public function test_training_refuses_when_no_usable_dataset(): void
    {
        $this->actingAs($this->user('admin'))->postJson('/app/training')
            ->assertStatus(409)->assertJsonPath('message', 'Aktifkan minimal satu dataset untuk pelatihan.');

        $this->upload($this->user('user'), "payload,label\nx,1\n")->assertForbidden();
    }

    public function test_website_key_connects_and_logs_the_site_name(): void
    {
        Http::fake(['*/predict' => Http::response(['prediction' => 1, 'attack_type' => 'SQL Injection', 'confidence_score' => 99.0, 'inspection_time_ms' => 5])]);

        $key = $this->actingAs($owner = $this->user('user'))
            ->postJson('/app/api-clients', ['name' => 'Toko Kampus', 'domain' => 'toko.test'])
            ->assertCreated()->json('api_key');
        $this->assertStringStartsWith('swaf_', $key);
        $this->assertDatabaseMissing('api_clients', ['key_hash' => $key]); // only the hash is stored

        $this->getJson('/api/v1/ping', ['X-API-Key' => $key])->assertOk()->assertJson(['status' => 'ok', 'client' => 'Toko Kampus']);

        $this->postJson('/api/v1/inspect-traffic', ['url' => 'https://toko.test/search', 'query_params' => "q=1' OR '1'='1"], ['X-API-Key' => $key])
            ->assertOk()->assertJson(['action' => 'BLOCKED']);

        $client = ApiClient::first();
        $this->assertSame(2, $client->request_count);
        $this->assertNotNull($client->last_used_at);

        $this->actingAs($owner)->getJson('/app/logs')->assertJsonPath('data.0.site', 'Toko Kampus');
    }

    public function test_disabled_or_unknown_key_is_rejected(): void
    {
        [$client, $key] = ApiClient::issue('Blog', null, null);
        $client->update(['enabled' => false]);

        $this->getJson('/api/v1/ping', ['X-API-Key' => $key])->assertUnauthorized();
        $this->getJson('/api/v1/ping', ['X-API-Key' => 'swaf_wrong'])->assertUnauthorized();
        $this->actingAs(tap($this->user('user'))->update(['status' => 'inactive']))->postJson('/app/api-clients', ['name' => 'x'])->assertForbidden();
    }

    public function test_once_a_website_is_registered_requests_without_key_are_rejected(): void
    {
        ApiClient::issue('Blog', null, null);

        $this->postJson('/api/v1/scan', ['payload' => 'hello'])->assertUnauthorized();
    }
}
