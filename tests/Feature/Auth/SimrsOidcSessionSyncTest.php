<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\Oidc\SimrsOidcService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SimrsOidcSessionSyncTest extends TestCase
{
    use RefreshDatabase;

    private function createMockJwt(array $claims): string
    {
        $header = base64_encode(json_encode(['typ' => 'JWT', 'alg' => 'EdDSA']));
        $payload = base64_encode(json_encode($claims));
        $signature = base64_encode('mock-signature');

        return "{$header}.{$payload}.{$signature}";
    }

    private function oidcSessionPayload(array $overrides = []): array
    {
        $now = now()->timestamp;

        return array_merge([
            'simrs_oidc_authenticated' => true,
            'simrs_login_username' => '198501012010011001',
            'simrs_access_token' => 'active_access_token',
            'simrs_refresh_token' => 'active_refresh_token',
            'simrs_token_expires_in' => 900,
            'simrs_token_expires_at' => $now + 900,
            'simrs_last_verified_at' => $now,
        ], $overrides);
    }

    public function test_oidc_login_marks_session_and_ignores_remember_me_and_hides_checkbox(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);

        $loginPage = $this->get(route('login'));
        $loginPage->assertOk();
        $loginPage->assertDontSee('id="remember_simrs"', false);
        $loginPage->assertSee('id="remember_local"', false);

        $idToken = $this->createMockJwt([
            'sub' => 'simrs-sync-001',
            'nip' => '198501012010011001',
            'name' => 'Pegawai Uji OIDC',
            'email' => 'pegawai.uji@rsudkardinah.tegal.go.id',
        ]);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::response([
                'access_token' => 'access_login_001',
                'token_type' => 'Bearer',
                'expires_in' => 900,
                'refresh_token' => 'refresh_login_001',
                'id_token' => $idToken,
            ], 200),
            config('simrs_oidc.userinfo_endpoint') => Http::response([
                'sub' => 'simrs-sync-001',
                'username' => '198501012010011001',
                'name' => 'Pegawai Uji OIDC',
                'email' => 'pegawai.uji@rsudkardinah.tegal.go.id',
            ], 200),
        ]);

        $response = $this->post(route('login.sso'), [
            'username_simrs' => '198501012010011001',
            'password_simrs' => 'rahasia123',
            'remember' => '1',
        ]);

        $response->assertRedirect(route('operator.dashboard'));
        $this->assertAuthenticated();
        $this->assertTrue((bool) session('simrs_oidc_authenticated'));
        $this->assertSame('198501012010011001', session('simrs_login_username'));
        $this->assertNotNull(session('simrs_last_verified_at'));
        $this->assertNull(auth()->user()->fresh()->remember_token);
    }

    public function test_active_oidc_session_within_window_passes_without_remote_call_and_renders_guard(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Http::fake();

        $user = User::factory()->create([
            'role' => 'Operator',
            'nip' => '198501012010011001',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload())
            ->get(route('operator.dashboard'));

        $response->assertOk();
        $response->assertSee('id="oidc-session-guard-modal"', false);
        $this->assertAuthenticatedAs($user);
        Http::assertNothingSent();
    }

    public function test_near_expiry_oidc_session_auto_refreshes_and_rotates_tokens_transparently(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Config::set('simrs_oidc.auto_refresh_session', true);
        Config::set('simrs_oidc.refresh_leeway_seconds', 60);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::response([
                'access_token' => 'rotated_access_token_new',
                'token_type' => 'Bearer',
                'expires_in' => 900,
                'refresh_token' => 'rotated_refresh_token_new',
            ], 200),
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->addSeconds(30)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('rotated_access_token_new', session('simrs_access_token'));
        $this->assertSame('rotated_refresh_token_new', session('simrs_refresh_token'));
    }

    public function test_expired_oidc_session_with_rejected_refresh_logs_out_and_shows_login_banner(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Config::set('simrs_oidc.auto_refresh_session', true);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Refresh token expired or revoked',
            ], 400),
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->subSeconds(10)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');

        $loginScreen = $this->get(route('login'));
        $loginScreen->assertOk();
        $loginScreen->assertSee('Sesi SSO SIMRS Anda telah berakhir');
    }

    public function test_direct_mutating_request_when_oidc_expired_flashes_explicit_data_not_saved_notice(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::response([
                'error' => 'invalid_grant',
            ], 401),
        ]);

        $user = User::factory()->create([
            'name' => 'Nama Lama',
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->subSeconds(30)->timestamp,
            ]))
            ->patch(route('profile.update'), [
                'name' => 'Nama Baru Panjang',
                'email' => $user->email,
            ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error', function ($msg) {
            return str_contains((string) $msg, 'TIDAK TERSIMPAN');
        });
        $this->assertSame('Nama Lama', $user->fresh()->name);
    }

    public function test_periodic_userinfo_check_logs_out_when_revoked_and_refresh_rejected(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Config::set('simrs_oidc.session_check_interval', 300);

        Http::fake([
            config('simrs_oidc.userinfo_endpoint') => Http::response(['error' => 'invalid_token'], 401),
            config('simrs_oidc.token_endpoint') => Http::response(['error' => 'invalid_grant'], 401),
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->addSeconds(600)->timestamp,
                'simrs_last_verified_at' => now()->subSeconds(400)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    public function test_periodic_userinfo_401_recovers_if_refresh_token_is_still_valid(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Config::set('simrs_oidc.session_check_interval', 300);

        Http::fake([
            config('simrs_oidc.userinfo_endpoint') => Http::response(['error' => 'invalid_token'], 401),
            config('simrs_oidc.token_endpoint') => Http::response([
                'access_token' => 'recovered_access_token',
                'expires_in' => 900,
                'refresh_token' => 'recovered_refresh_token',
            ], 200),
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $response = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->addSeconds(600)->timestamp,
                'simrs_last_verified_at' => now()->subSeconds(400)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('recovered_access_token', session('simrs_access_token'));
    }

    public function test_opsi_1_tolerates_transient_unreachable_during_periodic_check_but_expires_when_token_past_expiry(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Config::set('simrs_oidc.session_check_interval', 300);
        Config::set('simrs_oidc.fail_closed_on_unreachable', false);

        Http::fake([
            config('simrs_oidc.userinfo_endpoint') => function () {
                throw new ConnectionException('Temporary network blip');
            },
            config('simrs_oidc.token_endpoint') => function () {
                throw new ConnectionException('Temporary network blip');
            },
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        // 1. Access token belum habis + periodic check unreachable -> toleran (tetap login)
        $response1 = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->addSeconds(600)->timestamp,
                'simrs_last_verified_at' => now()->subSeconds(400)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $response1->assertOk();
        $this->assertAuthenticatedAs($user);

        // 2. Access token sudah benar-benar lewat batas + refresh unreachable -> logout paksa
        $response2 = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->subSeconds(5)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $this->assertGuest();
        $response2->assertRedirect(route('login'));
    }

    public function test_concurrent_token_rotation_reuses_recently_rotated_cache_without_duplicate_oidc_call(): void
    {
        Http::fake();

        $sessionId = 'parallel-session-xyz';
        $futureExpiry = now()->addSeconds(900)->timestamp;

        Cache::put("simrs_oidc_rotated:{$sessionId}", [
            'previous_refresh_token' => 'old_refresh_token_1',
            'access_token' => 'already_rotated_access_2',
            'refresh_token' => 'already_rotated_refresh_2',
            'expires_in' => 900,
            'expires_at' => $futureExpiry,
            'verified_at' => now()->timestamp,
        ], now()->addSeconds(30));

        $service = app(SimrsOidcService::class);
        $result = $service->rotateSessionTokenSafely(
            $sessionId,
            'old_refresh_token_1',
            now()->subSeconds(10)->timestamp
        );

        $this->assertSame('refreshed', $result['status']);
        $this->assertTrue($result['from_cache'] ?? false);
        $this->assertSame('already_rotated_access_2', session('simrs_access_token'));
        $this->assertSame('already_rotated_refresh_2', session('simrs_refresh_token'));
        Http::assertNothingSent();
    }

    public function test_ajax_request_and_session_status_endpoint_return_401_json_when_expired_or_guest(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::response(['error' => 'invalid_grant'], 401),
        ]);

        $user = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        // 1. Valid session-status -> 200 OK + csrf_token
        $validStatus = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload())
            ->getJson(route('auth.oidc.session-status'));

        $validStatus->assertOk()
            ->assertJson([
                'authenticated' => true,
                'oidc_synced' => true,
                'user_id' => $user->id,
            ])
            ->assertJsonStructure(['csrf_token', 'expires_at']);

        // 2. Expired OIDC session on AJAX request -> 401 JSON with OIDC_SESSION_EXPIRED & fresh csrf_token
        $expiredAjax = $this->actingAs($user)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->subSeconds(20)->timestamp,
            ]))
            ->getJson(route('auth.oidc.session-status'));

        $expiredAjax->assertStatus(401)
            ->assertJson([
                'authenticated' => false,
                'code' => 'OIDC_SESSION_EXPIRED',
            ])
            ->assertJsonStructure(['csrf_token', 'login_url', 'message']);
        $this->assertGuest();

        // 3. Already guest (mis. local session juga sudah habis) -> 401 JSON + csrf_token
        $guestStatus = $this->getJson(route('auth.oidc.session-status'));
        $guestStatus->assertStatus(401)
            ->assertJson([
                'authenticated' => false,
                'code' => 'OIDC_SESSION_EXPIRED',
            ])
            ->assertJsonStructure(['csrf_token', 'login_url']);
    }

    public function test_in_page_reauthenticate_renews_same_user_handles_wrong_password_and_flags_user_switch(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);

        $userA = User::factory()->create([
            'name' => 'Operator A',
            'nip' => 'operator.a',
            'email' => 'operator.a@rsudkardinah.tegal.go.id',
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $userB = User::factory()->create([
            'name' => 'Supervisor B',
            'nip' => 'supervisor.b',
            'email' => 'supervisor.b@rsudkardinah.tegal.go.id',
            'role' => 'Supervisor',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $jwtA = $this->createMockJwt([
            'sub' => 'sub-op-a',
            'nip' => 'operator.a',
            'name' => 'Operator A',
            'email' => 'operator.a@rsudkardinah.tegal.go.id',
        ]);

        $jwtB = $this->createMockJwt([
            'sub' => 'sub-sup-b',
            'nip' => 'supervisor.b',
            'name' => 'Supervisor B',
            'email' => 'supervisor.b@rsudkardinah.tegal.go.id',
        ]);

        Http::fake([
            config('simrs_oidc.token_endpoint') => Http::sequence()
                ->push(['error' => 'invalid_grant'], 400)
                ->push([
                    'access_token' => 'fresh_reauth_access_a',
                    'expires_in' => 900,
                    'refresh_token' => 'fresh_reauth_refresh_a',
                    'id_token' => $jwtA,
                ], 200)
                ->push([
                    'access_token' => 'fresh_reauth_access_b',
                    'expires_in' => 900,
                    'refresh_token' => 'fresh_reauth_refresh_b',
                    'id_token' => $jwtB,
                ], 200),
            config('simrs_oidc.userinfo_endpoint') => Http::sequence()
                ->push([
                    'sub' => 'sub-op-a',
                    'username' => 'operator.a',
                    'name' => 'Operator A',
                    'email' => 'operator.a@rsudkardinah.tegal.go.id',
                ], 200)
                ->push([
                    'sub' => 'sub-sup-b',
                    'username' => 'supervisor.b',
                    'name' => 'Supervisor B',
                    'email' => 'supervisor.b@rsudkardinah.tegal.go.id',
                ], 200),
        ]);

        // 1. Password salah -> 422 JSON
        $wrongResp = $this->postJson(route('auth.oidc.reauthenticate'), [
            'username_simrs' => 'operator.a',
            'password_simrs' => 'salah',
            'expected_user_id' => $userA->id,
        ]);
        $wrongResp->assertStatus(422)->assertJson(['authenticated' => false]);
        $this->assertGuest();

        // 2. Password benar untuk user yang sama -> 200 OK, same_user: true, sesi pulih
        $okResp = $this->postJson(route('auth.oidc.reauthenticate'), [
            'username_simrs' => 'operator.a',
            'password_simrs' => 'benar123',
            'expected_user_id' => $userA->id,
        ]);

        $okResp->assertOk()
            ->assertJson([
                'authenticated' => true,
                'same_user' => true,
            ])
            ->assertJsonStructure(['csrf_token']);

        $this->assertAuthenticatedAs($userA);
        $this->assertSame('fresh_reauth_access_a', session('simrs_access_token'));
        $this->assertTrue((bool) session('simrs_oidc_authenticated'));

        // 3. Re-auth dengan akun berbeda -> same_user: false & redirect_url ke dashboard akun baru
        $switchResp = $this->postJson(route('auth.oidc.reauthenticate'), [
            'username_simrs' => 'supervisor.b',
            'password_simrs' => 'benar123',
            'expected_user_id' => $userA->id,
        ]);

        $switchResp->assertOk()
            ->assertJson([
                'authenticated' => true,
                'same_user' => false,
                'redirect_url' => route('supervisor.dashboard'),
            ]);
        $this->assertAuthenticatedAs($userB);
    }

    public function test_local_account_is_unaffected_and_does_not_render_oidc_guard_and_kill_switch_works(): void
    {
        Config::set('simrs_oidc.enabled', true);
        Config::set('simrs_oidc.sync_session', true);
        Http::fake();

        $localUser = User::factory()->create([
            'email' => 'lokal.op@hospital.com',
            'password' => Hash::make('secret123'),
            'role' => 'Operator',
            'auth_provider' => 'local',
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => 'lokal.op@hospital.com',
            'password' => 'secret123',
        ])->assertRedirect(route('operator.dashboard'));

        $dash = $this->get(route('operator.dashboard'));
        $dash->assertOk();
        $dash->assertDontSee('id="oidc-session-guard-modal"', false);
        Http::assertNothingSent();

        // Kill-switch SIMRS_OIDC_SYNC_SESSION=false mengabaikan token expired
        Config::set('simrs_oidc.sync_session', false);

        $oidcUser = User::factory()->create([
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        $killSwitchResp = $this->actingAs($oidcUser)
            ->withSession($this->oidcSessionPayload([
                'simrs_token_expires_at' => now()->subSeconds(500)->timestamp,
            ]))
            ->get(route('operator.dashboard'));

        $killSwitchResp->assertOk();
        $killSwitchResp->assertDontSee('id="oidc-session-guard-modal"', false);
        $this->assertAuthenticatedAs($oidcUser);
        Http::assertNothingSent();
    }
}
