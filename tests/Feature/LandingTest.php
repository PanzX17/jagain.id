<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_is_public_and_links_to_login(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="lp-nav"', false)
            ->assertSee('id="contact-form"', false)
            ->assertSee(route('login'), false);
    }

    public function test_signed_in_user_is_sent_to_the_dashboard_from_the_landing_page(): void
    {
        $user = User::create([
            'name' => 'Admin', 'email' => 'admin@test.local', 'password' => 'password123', 'role' => 'admin', 'status' => 'active',
        ]);
        $this->actingAs($user)->get('/')->assertOk()->assertSee(route('dashboard'), false);
    }

    public function test_logout_goes_home_and_auth_pages_link_back(): void
    {
        $user = User::create([
            'name' => 'Budi', 'email' => 'budi@test.local', 'password' => 'password123', 'role' => 'user', 'status' => 'active',
        ]);
        $this->actingAs($user)->post('/logout')->assertRedirect(route('landing'));
        $this->assertGuest();

        foreach (['/login', '/register'] as $page) {
            $this->get($page)->assertOk()->assertSee('Kembali ke beranda');
        }
    }

    public function test_contact_message_is_stored(): void
    {
        $this->postJson('/contact', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'message' => 'Saya ingin memasang jagain.id di toko online saya.',
        ])->assertCreated()->assertJsonPath('message', 'Terima kasih, pesan Anda sudah kami terima.');

        $this->assertDatabaseHas('contact_messages', ['email' => 'budi@example.com', 'name' => 'Budi']);
    }

    public function test_contact_form_is_validated_and_nothing_is_stored(): void
    {
        $this->postJson('/contact', ['name' => '', 'email' => 'bukan-email', 'message' => 'pendek'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'message']);

        $this->assertDatabaseCount('contact_messages', 0);
    }
}
