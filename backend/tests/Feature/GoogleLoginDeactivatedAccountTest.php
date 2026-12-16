<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

/**
 * TASK-864 (feature 20261116-exclusao-de-conta): o login com o Google reativa conta desativada.
 */
class GoogleLoginDeactivatedAccountTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['services.frontend_app_url' => 'http://localhost:3000/app']);
    }

    private function googleUser(string $id, string $email = 'ana@example.com'): SocialiteUser
    {
        $g = new SocialiteUser;
        $g->id = $id;
        $g->email = $email;
        $g->name = 'Ana Google';
        $g->avatar = 'https://google.example/pic.jpg';
        $g->setRaw(['email_verified' => true]);

        return $g;
    }

    private function loginCallback(SocialiteUser $google): \Illuminate\Testing\TestResponse
    {
        Socialite::fake('google', $google);
        $state = Str::random(40);
        Cache::put("google_oauth_state:{$state}", ['intent' => 'login'], now()->addMinutes(5));

        return $this->get('/api/auth/google/callback?state='.urlencode($state));
    }

    private function tokenFrom($response): string
    {
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return Cache::get("google_login_code:{$query['google_code']}");
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
    }

    /** Conta com um token emitido antes de desativar e desativada logo depois. */
    private function deactivatedWithOldToken(array $attrs): array
    {
        $user = User::factory()->create($attrs);
        $old = auth('api')->login($user);
        $this->travel(2)->seconds();
        $user->forceFill(['deactivated_at' => now()])->save();
        $this->travel(2)->seconds();
        $this->freshRequest();

        return [$user, $old];
    }

    public function test_deactivated_account_found_by_google_id_is_reactivated(): void
    {
        [$user, $old] = $this->deactivatedWithOldToken(['google_id' => 'g-1', 'email' => 'outro@example.com']);

        $response = $this->loginCallback($this->googleUser('g-1'));

        $response->assertStatus(302);
        $fresh = $user->fresh();
        $this->assertNull($fresh->deactivated_at);
        $this->assertNotNull($fresh->sessions_valid_after);

        $new = $this->tokenFrom($response);
        $this->freshRequest();
        $this->withToken($old)->getJson('/api/me')->assertStatus(401);
        $this->freshRequest();
        $this->withToken($new)->getJson('/api/me')->assertStatus(200)->assertJsonPath('id', $user->id);
    }

    public function test_deactivated_account_found_by_verified_email_is_reactivated(): void
    {
        [$user] = $this->deactivatedWithOldToken(['google_id' => null, 'email' => 'ana@example.com']);

        $response = $this->loginCallback($this->googleUser('g-2'));

        $response->assertStatus(302);
        $fresh = $user->fresh();
        $this->assertNull($fresh->deactivated_at);
        $this->assertSame('g-2', $fresh->google_id);
        $this->freshRequest();
        $this->withToken($this->tokenFrom($response))->getJson('/api/me')->assertStatus(200);
    }

    public function test_active_account_is_not_touched_by_reactivation(): void
    {
        $user = User::factory()->create(['google_id' => 'g-3', 'email' => 'x@example.com']);

        $this->loginCallback($this->googleUser('g-3'))->assertStatus(302);

        $this->assertNull($user->fresh()->sessions_valid_after);
    }

    public function test_anonymized_account_does_not_match_and_a_new_account_is_created(): void
    {
        $anon = User::factory()->create([
            'google_id' => null,
            'email' => 'conta-excluida-99@invalid.example',
            'password' => Hash::make(Str::random(40)),
        ]);
        $anon->forceFill(['anonymized_at' => now()])->save();
        $before = User::count();

        $response = $this->loginCallback($this->googleUser('g-4'));

        $response->assertStatus(302);
        $this->assertSame($before + 1, User::count());
        $this->assertNotNull($anon->fresh()->anonymized_at);
        $this->assertNull($anon->fresh()->google_id);
        $this->assertDatabaseHas('ex_users', ['email' => 'ana@example.com', 'google_id' => 'g-4']);
    }
}
