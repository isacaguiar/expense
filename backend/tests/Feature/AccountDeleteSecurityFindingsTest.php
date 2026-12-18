<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * TASK-895: achados do `security-reviewer` na exclusão de conta. MÉDIO-1: os tokens de recuperação e de convite
 * vivem no cache, ligados ao e-mail que a exclusão libera; têm de sumir.
 */
class AccountDeleteSecurityFindingsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_cached_recovery_invitation_and_rate_tokens_die_with_the_account(): void
    {
        $ana = User::factory()->create();
        $other = User::factory()->create();
        $anaEmail = $ana->email;
        foreach (['password-reset-token:', 'invitation-token:', 'password-reset-rate:'] as $prefix) {
            Cache::put($prefix.$ana->email, 'tok', now()->addHour());
            Cache::put($prefix.$other->email, 'tok', now()->addHour());
        }

        app(AccountLifecycleService::class)->anonymize($ana);

        foreach (['password-reset-token:', 'invitation-token:', 'password-reset-rate:'] as $prefix) {
            $this->assertNull(Cache::get($prefix.$anaEmail), $prefix);
            $this->assertSame('tok', Cache::get($prefix.$other->email), 'a de outra pessoa fica');
        }
    }

    public function test_a_dry_run_keeps_the_cached_tokens(): void
    {
        $ana = User::factory()->create();
        Cache::put('password-reset-token:'.$ana->email, 'tok', now()->addHour());

        app(AccountLifecycleService::class)->anonymize($ana, dryRun: true);

        $this->assertSame('tok', Cache::get('password-reset-token:'.$ana->email));
    }
}
