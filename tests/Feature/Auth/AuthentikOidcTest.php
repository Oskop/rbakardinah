<?php

namespace Tests\Feature\Auth;

use App\Models\Unit;
use App\Models\User;
use App\Services\Auth\Authentik\AuthentikOidcService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthentikOidcTest extends TestCase
{
    use RefreshDatabase;

    private function samplePegawaiClaims(array $overrides = []): array
    {
        return array_merge([
            'sub' => '000000000624',
            'username' => 'raga.silinapas',
            'preferred_username' => 'raga.silinapas',
            'nama' => 'RAGA SILINAPAS, S.Kom.',
            'nip' => '198503192011011011',
            'nik' => '3327061903850007',
            'email' => 'raga@rs.co.id',
            'unit_id' => '000000000001',
            'unit_nama' => 'IT',
            'jabatan_id' => '00001',
            'jabatan_nm' => 'Staf',
            'kategori_pegawai' => 'Non Medis',
            'is_dpjp' => true,
            'kode_dpjp_bpjs' => '12903',
            'role' => ['000000000001:IT'],
            'akses' => ['A01:Master'],
            'lokasi' => ['01.01:POLI ANAK'],
        ], $overrides);
    }

    private function authentikSessionPayload(array $overrides = []): array
    {
        $now = now()->timestamp;

        return array_merge([
            'authentik_oidc_authenticated' => true,
            'authentik_access_token' => 'ak_active_access_token',
            'authentik_refresh_token' => 'ak_active_refresh_token',
            'authentik_token_expires_in' => 900,
            'authentik_token_expires_at' => $now + 900,
            'authentik_last_verified_at' => $now,
            'authentik_claims' => $this->samplePegawaiClaims(),
        ], $overrides);
    }

    public function test_redirect_generates_state_and_handles_disabled_toggle(): void
    {
        // Saat nonaktif -> kembali ke login dengan error
        Config::set('authentik_oidc.enabled', false);

        $disabled = $this->get(route('authentik.redirect'));
        $disabled->assertRedirect(route('login'));
        $disabled->assertSessionHas('error');

        // Saat aktif -> redirect ke authorize_url dengan parameter OIDC lengkap
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.client_id', 'sipakar-oidc');
        Config::set('authentik_oidc.authorize_url', 'https://auth.rsudkardinah.my.id/application/o/authorize/');
        Config::set('authentik_oidc.scopes', 'openid profile email simrs:pegawai');

        $response = $this->get(route('authentik.redirect'));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://auth.rsudkardinah.my.id/application/o/authorize/?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('code', $query['response_type'] ?? null);
        $this->assertSame('sipakar-oidc', $query['client_id'] ?? null);
        $this->assertSame('openid profile email simrs:pegawai', $query['scope'] ?? null);
        $this->assertSame(url('/auth/authentik/callback'), $query['redirect_uri'] ?? null);
        $this->assertNotEmpty($query['state'] ?? '');
        $this->assertSame($query['state'], session('authentik_oauth_state'));
    }

    public function test_trusted_proxy_forces_https_callback_uri_and_blocks_lan_spoofing(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('trustedproxy.proxies', '172.16.61.222');

        // 1. Request dari proxy tepercaya (172.16.61.222) -> redirect_uri HTTPS publik
        $trustedResp = $this->withServerVariables([
            'REMOTE_ADDR' => '172.16.61.222',
        ])->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'sipakar.rsudkardinah.my.id',
            'X-Forwarded-Port' => '443',
            'X-Forwarded-For' => '36.68.52.146',
        ])->get(route('authentik.redirect'));

        $trustedResp->assertRedirect();
        parse_str((string) parse_url((string) $trustedResp->headers->get('Location'), PHP_URL_QUERY), $trustedQuery);
        $this->assertSame('https://sipakar.rsudkardinah.my.id/auth/authentik/callback', $trustedQuery['redirect_uri'] ?? null);

        // 2. Klien LAN tidak tepercaya mengakses langsung http://172.16.61.249:8099 sambil memalsukan X-Forwarded-Proto & Host -> harus diabaikan!
        $spoofedResp = $this->withServerVariables([
            'REMOTE_ADDR' => '172.16.61.50',
        ])->withHeaders([
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'evil.example.com',
        ])->get('http://172.16.61.249:8099/auth/authentik/redirect');

        $spoofedResp->assertRedirect();
        parse_str((string) parse_url((string) $spoofedResp->headers->get('Location'), PHP_URL_QUERY), $spoofedQuery);
        $this->assertSame('http://172.16.61.249:8099/auth/authentik/callback', $spoofedQuery['redirect_uri'] ?? null);
        $this->assertStringNotContainsString('evil.example.com', (string) ($spoofedQuery['redirect_uri'] ?? ''));
    }

    public function test_callback_exchanges_code_jit_provisions_user_and_sanitizes_sensitive_claims(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.auto_provision', true);
        Config::set('authentik_oidc.default_role', 'Operator');

        Http::fake([
            config('authentik_oidc.token_url') => Http::response([
                'access_token' => 'ak_access_001',
                'refresh_token' => 'ak_refresh_001',
                'expires_in' => 900,
                'token_type' => 'Bearer',
            ], 200),
            config('authentik_oidc.userinfo_url') => Http::response(
                $this->samplePegawaiClaims([
                    'password_hash' => '$2y$12$shouldneverbestored',
                ]),
                200
            ),
        ]);

        $response = $this->withSession(['authentik_oauth_state' => 'valid-state-xyz'])
            ->get(route('authentik.callback', [
                'code' => 'auth-code-123',
                'state' => 'valid-state-xyz',
            ]));

        $response->assertRedirect(route('operator.dashboard'));
        $this->assertAuthenticated();

        /** @var User $user */
        $user = auth()->user();
        $this->assertSame('RAGA SILINAPAS, S.Kom.', $user->name);
        $this->assertSame('raga@rs.co.id', $user->email);
        $this->assertSame('000000000624', $user->simrs_sub);
        $this->assertSame('raga.silinapas', $user->nip);
        $this->assertSame('Operator', $user->role);
        $this->assertNull($user->unit_id); // Klaim SIMRS unit_id tidak menimpa units.id SiPakar
        $this->assertSame('simrs_oidc', $user->auth_provider);
        $this->assertSame('authentik_oidc', $user->simrs_metadata['oidc_source']);
        $this->assertSame('IT', $user->simrs_metadata['unit_nama']);
        $this->assertArrayNotHasKey('password_hash', $user->simrs_metadata);

        $this->assertTrue((bool) session('authentik_oidc_authenticated'));
        $this->assertFalse((bool) session('simrs_oidc_authenticated', false));
        $this->assertSame('ak_access_001', session('authentik_access_token'));
        $this->assertSame('ak_refresh_001', session('authentik_refresh_token'));
        $this->assertArrayNotHasKey('password_hash', session('authentik_claims'));
    }

    public function test_callback_matches_existing_legacy_simrs_supervisor_and_preserves_role_unit_and_permissions(): void
    {
        Config::set('authentik_oidc.enabled', true);

        $unit = Unit::create(['code' => 'PDE', 'name' => 'Instalasi PDE', 'is_active' => true]);

        $supervisor = User::factory()->create([
            'name' => 'Raga Lama',
            'email' => 'raga.lama@hospital.com',
            'simrs_sub' => '000000000624',
            'nip' => 'raga.silinapas',
            'role' => 'Supervisor',
            'unit_id' => $unit->id,
            'can_manage_risk' => false,
            'menu_permissions' => ['risk_management_monitor'],
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        Http::fake([
            config('authentik_oidc.token_url') => Http::response([
                'access_token' => 'ak_sup_access',
                'refresh_token' => 'ak_sup_refresh',
                'expires_in' => 900,
            ], 200),
            config('authentik_oidc.userinfo_url') => Http::response($this->samplePegawaiClaims(), 200),
        ]);

        $response = $this->withSession(['authentik_oauth_state' => 'state-sup'])
            ->get(route('authentik.callback', [
                'code' => 'code-sup',
                'state' => 'state-sup',
            ]));

        $response->assertRedirect(route('supervisor.dashboard'));
        $this->assertAuthenticatedAs($supervisor);
        $this->assertSame(1, User::count());

        $fresh = $supervisor->fresh();
        $this->assertSame('Supervisor', $fresh->role);
        $this->assertSame($unit->id, $fresh->unit_id);
        $this->assertSame(['risk_management_monitor'], $fresh->menu_permissions);
        $this->assertSame('raga.silinapas', $fresh->nip);
        $this->assertSame('RAGA SILINAPAS, S.Kom.', $fresh->name);
    }

    public function test_callback_rejects_unregistered_user_when_auto_provision_is_false(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.auto_provision', false);

        Http::fake([
            config('authentik_oidc.token_url') => Http::response([
                'access_token' => 'ak_unreg_access',
                'expires_in' => 900,
            ], 200),
            config('authentik_oidc.userinfo_url') => Http::response($this->samplePegawaiClaims(), 200),
        ]);

        $response = $this->withSession(['authentik_oauth_state' => 'state-no-jit'])
            ->get(route('authentik.callback', [
                'code' => 'code-no-jit',
                'state' => 'state-no-jit',
            ]));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
        $this->assertSame(0, User::count());
    }

    public function test_callback_rejects_state_mismatch_oauth_error_and_inactive_user(): void
    {
        Config::set('authentik_oidc.enabled', true);

        // 1. State mismatch
        $mismatch = $this->withSession(['authentik_oauth_state' => 'expected-state'])
            ->get(route('authentik.callback', [
                'code' => 'some-code',
                'state' => 'tampered-state',
            ]));
        $this->assertGuest();
        $mismatch->assertRedirect(route('login'))->assertSessionHas('error');

        // 2. OAuth error query
        $oauthErr = $this->withSession(['authentik_oauth_state' => 'expected-state'])
            ->get(route('authentik.callback', [
                'error' => 'access_denied',
                'error_description' => 'User cancelled login',
            ]));
        $this->assertGuest();
        $oauthErr->assertRedirect(route('login'))->assertSessionHas('error');

        // 3. Inactive user
        User::factory()->create([
            'simrs_sub' => '000000000624',
            'nip' => 'raga.silinapas',
            'role' => 'Operator',
            'is_active' => false,
        ]);

        Http::fake([
            config('authentik_oidc.token_url') => Http::response([
                'access_token' => 'ak_inactive_access',
                'expires_in' => 900,
            ], 200),
            config('authentik_oidc.userinfo_url') => Http::response($this->samplePegawaiClaims(), 200),
        ]);

        $inactiveResp = $this->withSession(['authentik_oauth_state' => 'state-inactive'])
            ->get(route('authentik.callback', [
                'code' => 'code-inactive',
                'state' => 'state-inactive',
            ]));
        $this->assertGuest();
        $inactiveResp->assertRedirect(route('login'))->assertSessionHas('error');
    }

    public function test_login_page_toggles_cleanly_between_coexistence_authentik_only_and_legacy_rollback(): void
    {
        // Mode 1: Coexistence (keduanya aktif -> masa transisi / cadangan LAN)
        Config::set('authentik_oidc.enabled', true);
        Config::set('simrs_oidc.enabled', true);

        $coexist = $this->get(route('login'));
        $coexist->assertOk()
            ->assertSee('Masuk dengan SSO Authentik')
            ->assertSee(route('authentik.redirect'), false)
            ->assertSee(route('login.sso'), false)
            ->assertSee('Akun Lokal SIPAKAR');

        // Mode 2: Cutover penuh ke Authentik (OIDC lama dimatikan)
        Config::set('authentik_oidc.enabled', true);
        Config::set('simrs_oidc.enabled', false);

        $cutover = $this->get(route('login'));
        $cutover->assertOk()
            ->assertSee('Masuk dengan SSO Authentik')
            ->assertDontSee(route('login.sso'), false)
            ->assertSee('Akun Lokal SIPAKAR');

        // Mode 3: Rollback instan ke OIDC lama
        Config::set('authentik_oidc.enabled', false);
        Config::set('simrs_oidc.enabled', true);

        $rollback = $this->get(route('login'));
        $rollback->assertOk()
            ->assertDontSee('Masuk dengan SSO Authentik')
            ->assertSee(route('login.sso'), false)
            ->assertSee('Akun Lokal SIPAKAR');
    }

    public function test_active_authentik_session_renders_dedicated_guard_and_reuses_rotation_cache(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.sync_session', true);
        Http::fake();

        $user = User::factory()->create([
            'name' => 'Pegawai Authentik',
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        // 1. Sesi aktif -> render <x-authentik-session-guard /> dan BUKAN guard OIDC lama
        $activeDash = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload())
            ->get(route('operator.dashboard'));

        $activeDash->assertOk()
            ->assertSee('id="authentik-session-guard-modal"', false)
            ->assertDontSee('id="oidc-session-guard-modal"', false);
        Http::assertNothingSent();

        // 2. Concurrent token rotation memanfaatkan cache tanpa memanggil server Authentik ulang
        $sessionId = 'ak-parallel-session';
        Cache::put("authentik_oidc_rotated:{$sessionId}", [
            'previous_refresh_token' => 'ak_old_ref',
            'access_token' => 'ak_cached_access',
            'refresh_token' => 'ak_cached_refresh',
            'expires_in' => 900,
            'expires_at' => now()->addSeconds(900)->timestamp,
            'verified_at' => now()->timestamp,
        ], now()->addSeconds(30));

        $rot = app(AuthentikOidcService::class)->rotateSessionTokenSafely(
            $sessionId,
            'ak_old_ref',
            now()->subSeconds(10)->timestamp
        );
        $this->assertSame('refreshed', $rot['status']);
        $this->assertTrue($rot['from_cache'] ?? false);
        Http::assertNothingSent();
    }

    public function test_authentik_session_sync_middleware_auto_refreshes_detects_revocation_and_protects_direct_post(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.sync_session', true);
        Config::set('authentik_oidc.auto_refresh_session', true);
        Config::set('authentik_oidc.session_check_interval', 300);
        Config::set('authentik_oidc.fail_closed_on_unreachable', false);

        $user = User::factory()->create([
            'name' => 'Pegawai Authentik',
            'role' => 'Operator',
            'auth_provider' => 'simrs_oidc',
            'is_active' => true,
        ]);

        Http::fake([
            config('authentik_oidc.token_url') => Http::sequence()
                ->push([
                    'access_token' => 'ak_rotated_access_2',
                    'refresh_token' => 'ak_rotated_refresh_2',
                    'expires_in' => 900,
                ], 200)
                ->push(['error' => 'invalid_grant'], 401)
                ->push(['error' => 'invalid_grant'], 401)
                ->push(['error' => 'invalid_grant'], 401),
            config('authentik_oidc.userinfo_url') => Http::sequence()
                ->push(function () {
                    throw new ConnectionException('Brief network timeout');
                })
                ->push(['error' => 'invalid_token'], 401),
        ]);

        // 1. Near-expiry auto-refresh sukses
        $refreshed = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload([
                'authentik_token_expires_at' => now()->addSeconds(20)->timestamp,
            ]))
            ->get(route('operator.dashboard'));
        $refreshed->assertOk();
        $this->assertSame('ak_rotated_access_2', session('authentik_access_token'));

        // 2. Opsi 1: Cek berkala UserInfo unreachable sebelum access_token habis -> toleran (tetap login)
        $tolerated = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload([
                'authentik_token_expires_at' => now()->addSeconds(600)->timestamp,
                'authentik_last_verified_at' => now()->subSeconds(400)->timestamp,
            ]))
            ->get(route('operator.dashboard'));
        $tolerated->assertOk();
        $this->assertAuthenticatedAs($user);

        // 3. Cek berkala UserInfo 401 + refresh ditolak 401 -> logout paksa
        $revoked = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload([
                'authentik_token_expires_at' => now()->addSeconds(600)->timestamp,
                'authentik_last_verified_at' => now()->subSeconds(400)->timestamp,
            ]))
            ->get(route('operator.dashboard'));
        $this->assertGuest();
        $revoked->assertRedirect(route('login'))->assertSessionHas('error');

        // 4. Direct mutating PATCH saat sesi Authentik expired -> logout + pesan TIDAK TERSIMPAN + data tak berubah
        $mutatingExpired = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload([
                'authentik_token_expires_at' => now()->subSeconds(20)->timestamp,
            ]))
            ->patch(route('profile.update'), [
                'name' => 'Harusnya Tidak Tersimpan',
                'email' => $user->email,
            ]);
        $this->assertGuest();
        $mutatingExpired->assertRedirect(route('login'))
            ->assertSessionHas('error', fn ($m) => str_contains((string) $m, 'TIDAK TERSIMPAN'));
        $this->assertSame('Pegawai Authentik', $user->fresh()->name);

        // 5. Session-status endpoint mengembalikan 401 AUTHENTIK_SESSION_EXPIRED + popup_url saat expired
        $statusExpired = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload([
                'authentik_token_expires_at' => now()->subSeconds(20)->timestamp,
            ]))
            ->getJson(route('authentik.session-status'));
        $statusExpired->assertStatus(401)
            ->assertJson([
                'authenticated' => false,
                'code' => 'AUTHENTIK_SESSION_EXPIRED',
            ])
            ->assertJsonStructure(['csrf_token', 'login_url', 'popup_url']);
        $this->assertGuest();
    }

    public function test_popup_reauth_callback_returns_postmessage_payload_with_same_user_check(): void
    {
        Config::set('authentik_oidc.enabled', true);

        $userA = User::factory()->create([
            'simrs_sub' => 'sub-a',
            'nip' => 'user.a',
            'role' => 'Operator',
            'is_active' => true,
        ]);

        $userB = User::factory()->create([
            'simrs_sub' => 'sub-b',
            'nip' => 'user.b',
            'role' => 'Supervisor',
            'is_active' => true,
        ]);

        Http::fake([
            config('authentik_oidc.token_url') => Http::sequence()
                ->push(['access_token' => 'ak_pop_a', 'refresh_token' => 'ak_pop_ref_a', 'expires_in' => 900], 200)
                ->push(['access_token' => 'ak_pop_b', 'refresh_token' => 'ak_pop_ref_b', 'expires_in' => 900], 200),
            config('authentik_oidc.userinfo_url') => Http::sequence()
                ->push($this->samplePegawaiClaims(['sub' => 'sub-a', 'username' => 'user.a', 'email' => $userA->email]), 200)
                ->push($this->samplePegawaiClaims(['sub' => 'sub-b', 'username' => 'user.b', 'email' => $userB->email]), 200),
        ]);

        // 1. Popup re-auth untuk user yang SAMA -> same_user: true
        $redirectPopup = $this->get(route('authentik.redirect', [
            'popup' => 1,
            'expected_user_id' => $userA->id,
        ]));
        $redirectPopup->assertRedirect();
        $stateA = session('authentik_oauth_state');

        $cbSame = $this->get(route('authentik.callback', [
            'code' => 'pop-code-a',
            'state' => $stateA,
        ]));
        $cbSame->assertOk()
            ->assertSee('AUTHENTIK_REAUTH_RESULT', false)
            ->assertSee('"authenticated":true', false)
            ->assertSee('"same_user":true', false);
        $this->assertAuthenticatedAs($userA);

        // 2. Popup re-auth dengan user BERBEDA -> same_user: false & redirect ke dashboard baru
        $cbDiff = $this->withSession([
            'authentik_oauth_state' => 'state-pop-b',
            'authentik_oauth_popup' => true,
            'authentik_oauth_expected_user_id' => $userA->id,
        ])->get(route('authentik.callback', [
            'code' => 'pop-code-b',
            'state' => 'state-pop-b',
        ]));

        $cbDiff->assertOk()
            ->assertSee('AUTHENTIK_REAUTH_RESULT', false)
            ->assertSee('"same_user":false', false);
        $this->assertAuthenticatedAs($userB);
    }

    public function test_logout_supports_optional_authentik_slo_redirect(): void
    {
        Config::set('authentik_oidc.enabled', true);
        Config::set('authentik_oidc.end_session_url', 'https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/end-session/');

        $user = User::factory()->create(['role' => 'Operator', 'is_active' => true]);

        // Default slo_enabled = false -> kembali ke /
        Config::set('authentik_oidc.slo_enabled', false);
        $localLogout = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload())
            ->post(route('logout'));
        $this->assertGuest();
        $localLogout->assertRedirect('/');

        // Saat slo_enabled = true -> redirect ke end_session_url Authentik
        Config::set('authentik_oidc.slo_enabled', true);
        $sloLogout = $this->actingAs($user)
            ->withSession($this->authentikSessionPayload())
            ->post(route('logout'));
        $this->assertGuest();
        $sloLogout->assertRedirect('https://auth.rsudkardinah.my.id/application/o/sipakar-oidc/end-session/');
    }
}
