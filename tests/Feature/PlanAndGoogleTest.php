<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class PlanAndGoogleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'user'): User
    {
        return User::create(['name' => $email, 'email' => $email, 'password' => 'password123', 'role' => $role, 'status' => 'active']);
    }

    private function fakeGoogle(string $email, bool $verified = true, string $id = 'g-1'): void
    {
        config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secret']);
        $google = (new GoogleUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'name' => 'Orang Google', 'email' => $email]);
        Socialite::shouldReceive('driver->user')->andReturn($google);
    }

    public function test_paid_plan_needs_the_simulated_checkout(): void
    {
        $this->post('/register', [
            'name' => 'A', 'email' => 'a@test.local', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/plans');
        $user = User::where('email', 'a@test.local')->first();
        $this->assertSame('free', $user->fresh()->plan);
        $this->get('/dashboard')->assertRedirect('/plans'); // belum memilih paket

        $this->get('/plans/pro/checkout')->assertOk()->assertSee('Ini hanya simulasi')->assertDontSee('name="card', false);
        $this->post('/plans/pro')->assertRedirect('/dashboard');
        $this->assertSame('pro', $user->fresh()->plan);
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
        $this->post('/plans/gratisan')->assertNotFound();
    }

    public function test_plan_sets_the_website_limit(): void
    {
        $user = $this->user('a@test.local');
        $this->actingAs($user)->postJson('/app/api-clients', ['name' => 'Satu'])->assertCreated();
        $this->postJson('/app/api-clients', ['name' => 'Dua'])->assertStatus(422);

        $this->post('/plans/pro');
        $this->actingAs($user->fresh())->postJson('/app/api-clients', ['name' => 'Dua'])->assertCreated();
    }

    public function test_changing_plan_applies_the_website_limit_immediately(): void
    {
        $user = $this->user('p@test.local');
        $this->actingAs($user)->post('/plans/pro');
        foreach (['A', 'B', 'C'] as $n) {
            $this->actingAs($user->fresh())->postJson('/app/api-clients', ['name' => $n])->assertCreated();
        }
        $state = fn () => ApiClient::where('created_by', $user->id)->orderBy('id')->pluck('enabled')->all();
        $this->assertSame([true, true, true], $state());

        $this->actingAs($user->fresh())->post('/plans/free')->assertRedirect('/dashboard');
        $this->assertSame([true, false, false], $state());
        $locked = ApiClient::where('created_by', $user->id)->orderBy('id')->get()[1];
        $this->assertTrue($locked->plan_locked);
        $this->assertNull(ApiClient::findActiveByKey('tidak-ada'));

        $this->actingAs($user->fresh())->patchJson("/app/api-clients/{$locked->id}", ['enabled' => true])->assertStatus(422);

        $this->actingAs($user->fresh())->post('/plans/pro');
        $this->assertSame([true, true, true], $state());
        $this->actingAs($user->fresh())->getJson('/app/api-clients')->assertJsonPath('meta.limit', 5)->assertJsonPath('meta.used', 3);
    }

    public function test_plan_label_is_shown_next_to_the_profile(): void
    {
        $user = $this->user('badge@test.local');
        $this->actingAs($user)->post('/plans/pro');
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk()->assertSee('sb-plan', false)->assertSee('data-plan="pro"', false);
        $this->assertSame(9, config('waf.plans.pro.price'));
        $this->assertSame(29, config('waf.plans.business.price'));
    }

    public function test_google_button_and_routes_are_off_without_credentials(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/login')->assertOk()->assertDontSee('Lanjut dengan Google');
        $this->get('/auth/google')->assertNotFound();
    }

    public function test_google_creates_a_plain_user(): void
    {
        $this->fakeGoogle('baru@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect('/plans');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'baru@gmail.com', 'role' => 'user', 'google_id' => 'g-1']);
    }

    public function test_google_rejects_unverified_email(): void
    {
        $this->fakeGoogle('x@gmail.com', false);

        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_cannot_enter_an_admin_account(): void
    {
        $this->user('boss@gmail.com', 'admin');
        $this->fakeGoogle('boss@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_linking_an_existing_email_account_voids_its_old_password(): void
    {
        $this->user('korban@gmail.com'); // bisa saja didaftarkan orang lain
        $this->fakeGoogle('korban@gmail.com');

        $this->get('/auth/google/callback')->assertRedirect('/dashboard');
        $this->post('/logout');
        $this->post('/login', ['email' => 'korban@gmail.com', 'password' => 'password123'])->assertSessionHasErrors('email');
    }
}
