<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\IpBlock;
use App\Models\ScanHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisitorBlockingTest extends TestCase
{
    use RefreshDatabase;

    private const ATTACKER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const NEIGHBOUR = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const IP = '203.0.113.10';

    private User $owner;
    private ApiClient $site;
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        // Model offline: aturan heuristik yang memutuskan.
        Http::fake(['*/predict' => Http::response('', 500)]);
        $this->owner = tap(User::create(['name' => 'P', 'email' => 'p@test.local', 'password' => 'password123', 'role' => 'user', 'status' => 'active']),
            fn (User $u) => $u->forceFill(['plan_chosen_at' => now()])->save());
        [$this->site, $this->key] = ApiClient::issue('Toko', 'toko.example.com', $this->owner->id);
    }

    private function hit(string $device = self::ATTACKER, array $extra = [])
    {
        return $this->postJson('/api/v1/inspect-traffic', $extra + [
            'url' => 'https://toko.example.com/', 'method' => 'GET', 'ip_address' => self::IP,
            'track' => true, 'device_id' => $device, 'user_agent' => 'Chrome',
        ], ['X-API-Key' => $this->key])->assertOk();
    }

    private function attack(string $device = self::ATTACKER, array $extra = [])
    {
        return $this->hit($device, $extra + ['query_params' => "q=1' OR '1'='1"]);
    }

    public function test_plain_visit_is_counted_without_creating_a_log(): void
    {
        $this->hit()->assertJson(['action' => 'ALLOWED'])->assertJsonMissingPath('page');

        $this->assertSame(0, ScanHistory::count());
        $this->assertDatabaseHas('site_visitors', ['ip_address' => self::IP, 'device_id' => self::ATTACKER, 'requests' => 1]);
    }

    public function test_attacks_escalate_to_a_temporary_then_permanent_block_of_that_device_only(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->attack()->assertJson(['action' => 'BLOCKED'])->assertJsonPath('page_status', 403)->assertJsonMissingPath('block');
        }
        $this->attack()->assertJsonPath('block.kind', 'temp');
        $this->hit()->assertJsonPath('action', 'BLOCKED')->assertJsonPath('block.kind', 'temp');
        // Perangkat lain di Wi-Fi (IP) yang sama tidak terkena.
        $this->hit(self::NEIGHBOUR)->assertJsonPath('action', 'ALLOWED');

        $this->travel(31)->minutes();
        $this->hit()->assertJsonPath('action', 'ALLOWED');
        for ($i = 0; $i < 4; $i++) {
            $this->attack();
        }
        $this->attack()->assertJsonPath('block.kind', 'permanent');
    }

    public function test_attack_on_a_login_form_asks_for_a_decoy_until_the_visitor_is_blocked(): void
    {
        $login = ['url' => 'https://toko.example.com/api/auth/login', 'method' => 'POST', 'body' => '{"email":"admin\' OR \'1\'=\'1"}', 'query_params' => ''];

        $this->hit(self::ATTACKER, $login)->assertJsonPath('decoy', true)->assertJsonPath('action', 'BLOCKED');
        // Serangan di halaman lain tidak memakai pengecoh.
        $this->attack(self::NEIGHBOUR)->assertJsonMissingPath('decoy');

        for ($i = 0; $i < 3; $i++) {
            $this->hit(self::ATTACKER, $login);
        }
        $this->hit(self::ATTACKER, $login)->assertJsonPath('block.kind', 'temp')->assertJsonMissingPath('decoy');
    }

    public function test_allow_list_is_never_blocked_but_attacks_are_still_rejected(): void
    {
        $url = "/app/api-clients/{$this->site->id}/blocks";
        $this->actingAs($this->owner)->postJson($url, ['ip_address' => self::IP, 'device_id' => self::ATTACKER, 'kind' => 'permanent'])->assertCreated();
        $this->postJson($url, ['ip_address' => self::IP, 'kind' => 'allow'])->assertCreated();

        for ($i = 0; $i < 7; $i++) {
            $this->attack()->assertJsonPath('action', 'BLOCKED')->assertJsonMissingPath('block');
        }
        $this->hit()->assertJsonPath('action', 'ALLOWED');

        // Aturan untuk satu perangkat tetap bisa dibuat di bawah IP yang aman.
        $this->actingAs($this->owner)->postJson($url, ['ip_address' => self::IP, 'device_id' => self::NEIGHBOUR, 'kind' => 'permanent']);
        $this->hit(self::NEIGHBOUR)->assertJsonPath('action', 'BLOCKED');
    }

    public function test_brute_force_login_and_flooding_are_limited(): void
    {
        $this->site->update(['login_limit' => 3, 'rate_limit' => 10]);
        $login = ['url' => 'https://toko.example.com/login', 'method' => 'POST', 'body' => '{"email":"a@b.test"}'];
        $this->hit(self::ATTACKER, $login);
        $this->hit(self::ATTACKER, $login);
        $this->hit(self::ATTACKER, $login)->assertJsonPath('block.kind', 'temp');

        for ($i = 0; $i < 10; $i++) {
            $this->hit(self::NEIGHBOUR)->assertJsonPath('action', 'ALLOWED');
        }
        $this->hit(self::NEIGHBOUR)->assertJsonPath('block.kind', 'throttle')->assertJsonPath('page_status', 429);
    }

    public function test_owner_blocks_unblocks_and_keeps_own_access(): void
    {
        $this->hit();
        $url = "/app/api-clients/{$this->site->id}";

        // Peringatan tampil sekali.
        $this->actingAs($this->owner)->postJson("$url/blocks", ['ip_address' => self::IP, 'device_id' => self::ATTACKER, 'kind' => 'warn'])->assertCreated();
        $this->hit()->assertJsonPath('block.kind', 'warn');
        $this->hit()->assertJsonPath('action', 'ALLOWED');

        // Seluruh IP diblokir, tetapi perangkat pemilik tetap masuk.
        $this->actingAs($this->owner)->postJson("$url/blocks", ['ip_address' => self::IP, 'kind' => 'permanent'])->assertCreated();
        $link = $this->postJson("$url/owner-link")->assertOk()->json('link');
        $this->hit(self::NEIGHBOUR)->assertJsonPath('action', 'BLOCKED');
        $this->hit(self::NEIGHBOUR, ['owner_token' => 'tebakan'])->assertJsonPath('action', 'BLOCKED');
        $this->hit(self::NEIGHBOUR, ['owner_token' => substr($link, strpos($link, '=') + 1)])->assertJsonPath('action', 'ALLOWED');

        $this->actingAs($this->owner)->getJson("$url/visitors")->assertOk()->assertJsonCount(1, 'blocks');
        $this->deleteJson("$url/blocks/" . IpBlock::active()->value('id'))->assertOk();
        $this->hit()->assertJsonPath('action', 'ALLOWED');
    }

    public function test_monitor_reports_attack_and_down_site_and_logs_stay_per_site(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->attack();
        }
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('', 503)]);
        app()->detectEnvironment(fn () => 'local');
        $this->artisan('jagain:health')->assertSuccessful();

        $res = $this->actingAs($this->owner)->getJson('/app/monitor')->assertOk()->assertJsonPath('sites.0.status', 'down');
        $messages = implode(' ', array_column($res->json('alerts'), 'message'));
        $this->assertStringContainsString('sedang diserang', $messages);
        $this->assertStringContainsString('tidak bisa diakses', $messages);

        $this->getJson("/app/logs?site={$this->site->id}")->assertJsonCount(3, 'data');
        $this->getJson('/app/logs?site=none')->assertJsonCount(0, 'data');
    }

    public function test_admin_can_change_a_subscriber_plan(): void
    {
        $admin = User::create(['name' => 'A', 'email' => 'a@test.local', 'password' => 'password123', 'role' => 'admin', 'status' => 'active']);

        $this->actingAs($admin)->patch("/app/users/{$this->owner->id}", ['role' => 'user', 'status' => 'active', 'plan' => 'pro']);

        $this->assertSame('pro', $this->owner->fresh()->plan);
        $this->get('/dashboard')->assertOk()->assertSee('1 / 5');
    }
}
