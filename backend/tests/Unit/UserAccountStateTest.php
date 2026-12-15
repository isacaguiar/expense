<?php

namespace Tests\Unit;

use App\Models\User;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Estado da conta (feature 20261116-exclusao-de-conta, TASK-857, plan §1): as marcas de desativada e de
 * anonimizada e o ponto único `receivesNotices()`, sem consulta ao banco (o cast de data precisa da aplicação no ar).
 */
class UserAccountStateTest extends TestCase
{
    private function user(?string $deactivatedAt = null, ?string $anonymizedAt = null): User
    {
        $user = new User;
        $user->deactivated_at = $deactivatedAt;
        $user->anonymized_at = $anonymizedAt;

        return $user;
    }

    public function test_an_active_account_has_no_mark_and_receives_notices(): void
    {
        $user = $this->user();

        $this->assertFalse($user->isDeactivated());
        $this->assertFalse($user->isAnonymized());
        $this->assertTrue($user->receivesNotices());
    }

    public function test_a_deactivated_account_does_not_receive_notices(): void
    {
        $user = $this->user('2026-12-15 10:00:00');

        $this->assertTrue($user->isDeactivated());
        $this->assertFalse($user->isAnonymized());
        $this->assertFalse($user->receivesNotices());
    }

    public function test_an_anonymized_account_does_not_receive_notices(): void
    {
        $user = $this->user(null, '2026-12-15 10:00:00');

        $this->assertFalse($user->isDeactivated());
        $this->assertTrue($user->isAnonymized());
        $this->assertFalse($user->receivesNotices());
    }

    public function test_a_deactivated_and_anonymized_account_has_both_marks(): void
    {
        $user = $this->user('2026-12-14 10:00:00', '2026-12-15 10:00:00');

        $this->assertTrue($user->isDeactivated());
        $this->assertTrue($user->isAnonymized());
        $this->assertFalse($user->receivesNotices());
    }

    public function test_the_three_columns_are_cast_to_datetime(): void
    {
        $user = $this->user('2026-12-14 10:00:00', '2026-12-15 10:00:00');
        $user->sessions_valid_after = '2026-12-16 10:00:00';

        $this->assertInstanceOf(Carbon::class, $user->deactivated_at);
        $this->assertInstanceOf(Carbon::class, $user->anonymized_at);
        $this->assertInstanceOf(Carbon::class, $user->sessions_valid_after);
        $this->assertNull($this->user()->deactivated_at);
    }

    public function test_the_marks_are_not_mass_assignable(): void
    {
        $user = new User([
            'name' => 'Ana',
            'deactivated_at' => '2026-12-15 10:00:00',
            'anonymized_at' => '2026-12-15 10:00:00',
            'sessions_valid_after' => '2026-12-15 10:00:00',
        ]);

        $this->assertNull($user->deactivated_at);
        $this->assertNull($user->anonymized_at);
        $this->assertNull($user->sessions_valid_after);
        $this->assertSame('Ana', $user->name);
    }

    public function test_the_marks_never_travel_in_the_json_of_a_user(): void
    {
        $user = $this->user('2026-12-14 10:00:00', '2026-12-15 10:00:00');
        $user->sessions_valid_after = '2026-12-16 10:00:00';

        $json = $user->toArray();

        $this->assertArrayNotHasKey('deactivated_at', $json);
        $this->assertArrayNotHasKey('anonymized_at', $json);
        $this->assertArrayNotHasKey('sessions_valid_after', $json);
    }
}
