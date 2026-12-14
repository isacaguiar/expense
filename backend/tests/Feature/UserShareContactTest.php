<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" é a coluna `ex_users.share_contact`
 * (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-790). Padrão Sim para todos, inclusive quem já
 * tinha conta antes da migration (R1), e a escolha nunca viaja no JSON de um `User` (D3-B): quem a devolve é o `GET /me`
 * e a resposta do `PUT /user/profile`, de forma explícita.
 */
class UserShareContactTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn('ex_users', 'share_contact'));
    }

    public function test_a_user_built_in_memory_shares_the_contact(): void
    {
        $this->assertTrue((new User)->share_contact);
    }

    public function test_a_user_made_by_the_factory_shares_the_contact_in_memory_and_in_the_database(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->share_contact);
        $this->assertTrue($user->fresh()->share_contact);
    }

    /**
     * Simula a conta que já existia antes da migration: o que a cobre é o padrão do banco, sem backfill e sem tela
     * de consentimento. O insert direto não passa pelo `$attributes` do modelo, então só o `DEFAULT` da coluna salva.
     */
    public function test_a_row_inserted_without_the_column_reads_as_sharing(): void
    {
        $id = DB::table('ex_users')->insertGetId([
            'name' => 'Conta antiga',
            'email' => 'conta.antiga@example.test',
            'password' => 'x',
            'role' => 'user',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertTrue(User::findOrFail($id)->share_contact);
    }

    public function test_a_value_stored_as_zero_reads_back_as_a_real_false(): void
    {
        $user = User::factory()->create();

        DB::table('ex_users')->where('id', $user->id)->update(['share_contact' => 0]);

        $this->assertFalse(User::findOrFail($user->id)->share_contact);
    }

    public function test_the_option_never_travels_in_the_serialized_user(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertArrayNotHasKey('share_contact', $user->toArray());
        $this->assertStringNotContainsString('share_contact', $user->toJson());
    }

    public function test_the_option_is_not_mass_assignable(): void
    {
        $this->assertFalse((new User)->isFillable('share_contact'));
    }
}
