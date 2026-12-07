<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ScanHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'user'): User
    {
        return tap(User::create(['name' => $email, 'email' => $email, 'password' => 'password123', 'role' => $role, 'status' => 'active']), fn (User $u) => $u->forceFill(['plan_chosen_at' => now()])->save());
    }

    private function log(int $clientId, string $payload): void
    {
        ScanHistory::create([
            'ip_address' => '10.0.0.1', 'endpoint' => '/', 'payload' => $payload, 'attack_type' => 'SQL Injection',
            'prediction' => 1, 'confidence' => 99, 'action' => 'BLOCKED', 'api_client_id' => $clientId,
        ]);
    }

    public function test_registration_always_creates_a_plain_user(): void
    {
        $this->post('/register', [
            'name' => 'Baru', 'email' => 'baru@test.local', 'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123', 'role' => 'admin', 'status' => 'active',
        ])->assertRedirect('/plans');

        $this->assertAuthenticated();
        $this->assertSame('user', User::where('email', 'baru@test.local')->value('role'));
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_password(): void
    {
        $this->user('ada@test.local');

        $this->post('/register', ['name' => 'X', 'email' => 'ada@test.local', 'password' => 'rahasia123', 'password_confirmation' => 'beda12345'])
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_user_sees_only_dashboard_logs_and_sites(): void
    {
        $this->actingAs($this->user('a@test.local'))->get('/dashboard')->assertOk()
            ->assertSee('data-nav="overview"', false)
            ->assertSee('data-nav="logs"', false)
            ->assertSee('data-nav="sites-keys"', false)
            ->assertDontSee('data-nav="inspect"', false)
            ->assertDontSee('data-nav="model"', false)
            ->assertDontSee('data-nav="datasets"', false)
            ->assertDontSee('data-nav="users"', false)
            ->assertDontSee('data-view="model"', false)
            ->assertDontSee('snip-deploy-vps', false);

        $this->getJson('/app/datasets')->assertForbidden();
        $this->getJson('/app/landing')->assertForbidden();
        $this->get('/app/logs/export')->assertForbidden();
        $this->deleteJson('/app/logs')->assertForbidden();
        $this->postJson('/app/scan', ['payload' => 'x'])->assertForbidden();
    }

    public function test_users_cannot_see_or_change_each_others_data(): void
    {
        $a = $this->user('a@test.local');
        $b = $this->user('b@test.local');
        [$siteA] = ApiClient::issue('Situs A', null, $a->id);
        [$siteB] = ApiClient::issue('Situs B', null, $b->id);
        $this->log($siteA->id, 'milik-a');
        $this->log($siteB->id, 'milik-b');

        $this->actingAs($a)->getJson('/app/logs')->assertJsonCount(1, 'data')->assertJsonPath('data.0.payload', 'milik-a');
        $this->getJson('/app/logs?q=milik-b')->assertJsonCount(0, 'data');
        $this->getJson('/app/stats')->assertJsonPath('total', 1)->assertJsonCount(1, 'recent');
        $this->getJson('/app/api-clients')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Situs A');
        $this->patchJson("/app/api-clients/{$siteB->id}", ['enabled' => false])->assertNotFound();
        $this->deleteJson("/app/api-clients/{$siteB->id}")->assertNotFound();
        $this->assertTrue($siteB->fresh()->enabled);

        $admin = $this->user('admin@test.local', 'admin');
        // Admin pun tidak bisa melihat atau menyentuh milik pelanggan.
        $this->actingAs($admin)->getJson('/app/logs')->assertJsonCount(0, 'data');
        $this->getJson("/app/logs?site={$siteA->id}")->assertJsonCount(0, 'data');
        $this->getJson('/app/stats')->assertJsonPath('total', 0);
        $this->getJson('/app/api-clients')->assertJsonCount(0, 'data');
        $this->getJson('/app/monitor')->assertJsonCount(0, 'sites');
        $this->getJson("/app/api-clients/{$siteA->id}/visitors")->assertNotFound();
        $this->postJson("/app/api-clients/{$siteA->id}/blocks", ['ip_address' => '10.0.0.1', 'kind' => 'permanent'])->assertNotFound();
        $this->postJson("/app/api-clients/{$siteA->id}/owner-link")->assertNotFound();
        $this->deleteJson('/app/logs')->assertJson(['deleted' => 0]);
        $this->assertSame(2, ScanHistory::count());
    }

    public function test_site_limit_and_deactivated_owner_key(): void
    {
        $a = $this->user('a@test.local');

        $key = $this->actingAs($a)->postJson('/app/api-clients', ['name' => 'Satu'])->assertCreated()->json('api_key');
        $this->postJson('/app/api-clients', ['name' => 'Dua'])->assertStatus(422);

        $this->assertNotNull(ApiClient::findActiveByKey($key));
        $a->update(['status' => 'inactive']);
        $this->assertNull(ApiClient::findActiveByKey($key));
    }
}
