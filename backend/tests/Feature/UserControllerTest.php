<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use DatabaseTransactions;

    private function tokenFor(User $user): string
    {
        return auth('api')->login($user);
    }

    public function test_user_can_update_own_profile(): void
    {
        $user = User::factory()->create(['name' => 'Nome Antigo', 'email' => 'antigo@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', [
                'name' => 'Nome Novo',
                'email' => 'novo@example.com',
                'pix' => 'novo@example.com',
            ]);

        $response->assertStatus(200)->assertJsonFragment(['name' => 'Nome Novo', 'email' => 'novo@example.com']);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'name' => 'Nome Novo', 'email' => 'novo@example.com']);
    }

    public function test_update_profile_rejects_email_already_used_by_another_user(): void
    {
        $user = User::factory()->create(['email' => 'meu@example.com']);
        User::factory()->create(['email' => 'ocupado@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', ['name' => 'Nome', 'email' => 'ocupado@example.com']);

        $response->assertStatus(422);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'email' => 'meu@example.com']);
    }

    public function test_update_profile_allows_keeping_the_same_email(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', ['name' => 'Nome Atualizado', 'email' => 'meu@example.com']);

        $response->assertStatus(200);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'name' => 'Nome Atualizado', 'email' => 'meu@example.com']);
    }

    public function test_update_profile_persists_whatsapp_and_notify_whatsapp(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', [
                'name' => 'Nome',
                'email' => 'meu@example.com',
                'whatsapp' => '(71) 99999-9999',
                'notify_whatsapp' => true,
            ]);

        $response->assertStatus(200)->assertJsonFragment(['whatsapp' => '(71) 99999-9999', 'notify_whatsapp' => true]);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'whatsapp' => '(71) 99999-9999', 'notify_whatsapp' => true]);
    }

    public function test_update_profile_rejects_whatsapp_in_invalid_format(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', [
                'name' => 'Nome',
                'email' => 'meu@example.com',
                'whatsapp' => '71999999999',
            ]);

        $response->assertStatus(422);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'whatsapp' => null]);
    }

    private const PIX_INVALID_MESSAGE = 'A chave Pix não é válida. Informe um CPF, CNPJ, celular (+55…), e-mail ou chave aleatória.';

    /**
     * Chave enviada e forma que fica gravada (feature 20261211-chave-pix-tipada-e-crc, TASK-753).
     *
     * @return array<string, array{string, string}>
     */
    public static function pixKeysAndTheirStoredForm(): array
    {
        return [
            'CPF' => ['52998224725', '52998224725'],
            'CNPJ' => ['11222333000181', '11222333000181'],
            'celular' => ['+5571999999999', '+5571999999999'],
            'e-mail' => ['ana@example.com', 'ana@example.com'],
            'e-mail com maiúsculas e espaços' => ['  Ana@Example.COM ', 'ana@example.com'],
            'chave aleatória' => ['123e4567-e89b-12d3-a456-426614174000', '123e4567-e89b-12d3-a456-426614174000'],
            'chave aleatória em maiúsculas' => ['123E4567-E89B-12D3-A456-426614174000', '123e4567-e89b-12d3-a456-426614174000'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidPixKeys(): array
    {
        return [
            'CPF com pontuação' => ['529.982.247-25'],
            'CPF com dígito verificador errado' => ['52998224726'],
            'CNPJ com dígito verificador errado' => ['11222333000182'],
            'celular com máscara' => ['(71) 99999-9999'],
            '11 dígitos de celular sem o +55' => ['71999999999'],
            'texto livre' => ['minha chave pix'],
            'e-mail com a parte local entre aspas' => ['"ana"@example.com'],
        ];
    }

    private function profilePayload(User $user, array $override = []): array
    {
        return array_merge(['name' => $user->name, 'email' => $user->email], $override);
    }

    /** @dataProvider pixKeysAndTheirStoredForm */
    public function test_update_profile_stores_each_pix_key_in_its_clean_form(string $sent, string $stored): void
    {
        $user = User::factory()->create();

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => $sent]));

        $response->assertStatus(200)->assertJsonFragment(['pix' => $stored]);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => $stored]);
    }

    /** @dataProvider invalidPixKeys */
    public function test_update_profile_rejects_an_invalid_pix_key_and_keeps_the_stored_one(string $sent): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => $sent, 'name' => 'Nome Que Nao Deve Gravar']));

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertSame(self::PIX_INVALID_MESSAGE, $response->json('errors.pix.0'));
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'antiga@example.com', 'name' => $user->name]);
    }

    /** @return array<string, array{?string}> */
    public static function emptyPixValues(): array
    {
        return ['vazio' => [''], 'só espaços' => ['   '], 'null' => [null]];
    }

    /** @dataProvider emptyPixValues */
    public function test_update_profile_with_an_empty_pix_clears_the_key(?string $empty): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => $empty]));

        $response->assertStatus(200);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => null]);
    }

    public function test_update_profile_with_a_non_string_pix_is_a_validation_error_not_a_server_error(): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => ['a', 'b']]));

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'antiga@example.com']);
    }

    public function test_update_profile_lets_a_user_with_an_old_invalid_key_change_only_the_name(): void
    {
        // P2: o perfil reenvia a chave inteira; se ela não mudou, não pode travar a troca do nome.
        $user = User::factory()->create(['name' => 'Nome Antigo', 'pix' => 'minha chave antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['name' => 'Nome Novo', 'pix' => 'minha chave antiga']));

        $response->assertStatus(200);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'name' => 'Nome Novo', 'pix' => 'minha chave antiga']);
    }

    public function test_update_profile_still_rejects_another_invalid_key_from_a_user_with_an_old_invalid_one(): void
    {
        $user = User::factory()->create(['pix' => 'minha chave antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => 'outra chave qualquer']));

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'minha chave antiga']);
    }

    public function test_update_profile_cleans_an_old_valid_key_saved_with_uppercase(): void
    {
        // Um e-mail antigo com maiúsculas está certo (o gerador manda a forma minúscula); ao salvar o perfil, vira a forma limpa.
        $user = User::factory()->create(['pix' => 'Ana@Example.com']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => 'Ana@Example.com']));

        $response->assertStatus(200);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'ana@example.com']);
    }

    public function test_update_profile_response_carries_the_pix_status_of_the_saved_key(): void
    {
        $user = User::factory()->create(['pix' => null]);
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => '52998224725']))
            ->assertStatus(200)->assertJsonPath('pix_status', 'ok');

        $this->withToken($token)
            ->putJson('/api/user/profile', $this->profilePayload($user, ['pix' => null]))
            ->assertStatus(200)->assertJsonPath('pix_status', 'none');
    }

    public function test_update_profile_response_keeps_saying_invalid_while_an_old_invalid_key_is_untouched(): void
    {
        // P2 deixa trocar só o nome, mas a resposta não pode fingir que a chave está certa: o aviso do topo segue.
        $user = User::factory()->create(['pix' => 'minha chave antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', $this->profilePayload($user, ['name' => 'Nome Novo', 'pix' => 'minha chave antiga']));

        $response->assertStatus(200)->assertJsonPath('pix_status', 'invalid')->assertJsonPath('pix', 'minha chave antiga');
    }

    /** @dataProvider pixKeysAndTheirStoredForm */
    public function test_atualizar_pix_stores_each_key_in_its_clean_form(string $sent, string $stored): void
    {
        $user = User::factory()->create(['pix' => null]);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/user/pix', ['pix' => $sent]);

        $response->assertStatus(200)->assertJsonFragment(['pix' => $stored]);
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => $stored]);
    }

    /** @dataProvider invalidPixKeys */
    public function test_atualizar_pix_rejects_an_invalid_key_and_keeps_the_stored_one(string $sent): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/user/pix', ['pix' => $sent]);

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertSame(self::PIX_INVALID_MESSAGE, $response->json('errors.pix.0'));
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'antiga@example.com']);
    }

    public function test_atualizar_pix_always_validates_even_when_repeating_the_old_invalid_value(): void
    {
        // P2: gravar a chave por esta rota é um ato explícito; ela não herda a tolerância do perfil.
        $user = User::factory()->create(['pix' => 'minha chave antiga']);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/user/pix', ['pix' => 'minha chave antiga']);

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'minha chave antiga']);
    }

    /** @dataProvider emptyPixValues */
    public function test_atualizar_pix_requires_a_key(?string $empty): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/user/pix', ['pix' => $empty]);

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
        $this->assertDatabaseHas('ex_users', ['id' => $user->id, 'pix' => 'antiga@example.com']);
    }

    public function test_atualizar_pix_with_a_non_string_value_is_a_validation_error_not_a_server_error(): void
    {
        $user = User::factory()->create(['pix' => 'antiga@example.com']);

        $response = $this->withToken($this->tokenFor($user))->postJson('/api/user/pix', ['pix' => ['a']]);

        $response->assertStatus(422)->assertJsonValidationErrors(['pix'], 'errors');
    }

    public function test_user_can_change_own_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/password', [
                'current_password' => 'senha-antiga',
                'new_password' => 'senha-nova-123',
                'new_password_confirmation' => 'senha-nova-123',
            ]);

        $response->assertStatus(200);
        $this->assertTrue(Hash::check('senha-nova-123', $user->refresh()->password));
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/password', [
                'current_password' => 'senha-errada',
                'new_password' => 'senha-nova-123',
                'new_password_confirmation' => 'senha-nova-123',
            ]);

        $response->assertStatus(422);
        $this->assertTrue(Hash::check('senha-antiga', $user->refresh()->password));
    }

    public function test_change_password_rejects_account_without_local_password(): void
    {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-x']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/password', [
                'current_password' => 'qualquer-coisa',
                'new_password' => 'senha-nova-123',
                'new_password_confirmation' => 'senha-nova-123',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.current_password.0', 'Esta conta não tem senha local definida.');
        $this->assertNull($user->refresh()->password);
    }

    public function test_change_password_rejects_mismatched_confirmation(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga']);

        $response = $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/password', [
                'current_password' => 'senha-antiga',
                'new_password' => 'senha-nova-123',
                'new_password_confirmation' => 'outra-coisa',
            ]);

        $response->assertStatus(422);
    }

    // --- opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-797) ---
    // `share_contact` vale Sim para todo mundo até a pessoa decidir. Campo ausente MANTÉM a escolha (R4): é o contrário de
    // `notify_whatsapp`, que vira falso quando falta, e a razão é o bundle web em cache religando o compartilhamento sem querer.

    private function saveProfile(User $user, array $extra = [])
    {
        return $this->withToken($this->tokenFor($user))
            ->putJson('/api/user/profile', array_merge(['name' => $user->name, 'email' => $user->email], $extra));
    }

    private function userWithChoice(bool $shares): User
    {
        $user = User::factory()->create(['name' => 'Nome']);
        $user->share_contact = $shares;
        $user->save();

        return $user;
    }

    public function test_update_profile_saves_share_contact_false_and_answers_it(): void
    {
        $user = $this->userWithChoice(true);

        $this->saveProfile($user, ['share_contact' => false])
            ->assertOk()
            ->assertJsonPath('share_contact', false);

        $this->assertFalse((bool) $user->fresh()->share_contact);
    }

    public function test_update_profile_saves_share_contact_true_and_answers_it(): void
    {
        $user = $this->userWithChoice(false);

        $this->saveProfile($user, ['share_contact' => true])
            ->assertOk()
            ->assertJsonPath('share_contact', true);

        $this->assertTrue((bool) $user->fresh()->share_contact);
    }

    public function test_update_profile_without_share_contact_keeps_a_no_choice(): void
    {
        $user = $this->userWithChoice(false);

        $this->saveProfile($user, ['name' => 'Só o nome mudou'])
            ->assertOk()
            ->assertJsonPath('name', 'Só o nome mudou')
            ->assertJsonPath('share_contact', false);

        $this->assertFalse((bool) $user->fresh()->share_contact, 'quem escolheu Não e salva só o nome segue com Não');
    }

    public function test_update_profile_without_share_contact_keeps_a_yes_choice(): void
    {
        $user = $this->userWithChoice(true);

        $this->saveProfile($user, ['name' => 'Só o nome mudou'])
            ->assertOk()
            ->assertJsonPath('share_contact', true);

        $this->assertTrue((bool) $user->fresh()->share_contact, 'quem tem Sim e salva sem o campo segue com Sim');
    }

    public function test_update_profile_rejects_a_non_boolean_share_contact_and_saves_nothing(): void
    {
        foreach (['talvez', null, '', ['sim'], 2] as $invalid) {
            $user = $this->userWithChoice(false);

            $response = $this->saveProfile($user, ['name' => 'Não deve gravar', 'share_contact' => $invalid]);

            $label = json_encode($invalid);
            $response->assertStatus(422);
            $this->assertArrayHasKey('share_contact', $response->json('errors'), "valor {$label}: o erro deve vir em errors.share_contact");
            $fresh = $user->fresh();
            $this->assertSame('Nome', $fresh->name, "valor {$label}: nada é gravado");
            $this->assertFalse((bool) $fresh->share_contact, "valor {$label}: a escolha não muda");
        }
    }

    public function test_update_profile_share_contact_does_not_change_the_other_contact_fields(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com', 'pix' => 'meu@example.com', 'whatsapp' => '(71) 99999-9999', 'notify_whatsapp' => true]);

        $this->saveProfile($user, ['pix' => 'meu@example.com', 'whatsapp' => '(71) 99999-9999', 'notify_whatsapp' => true, 'share_contact' => false])
            ->assertOk()
            ->assertJsonPath('pix', 'meu@example.com')
            ->assertJsonPath('whatsapp', '(71) 99999-9999')
            ->assertJsonPath('notify_whatsapp', true)
            ->assertJsonPath('share_contact', false);

        $fresh = $user->fresh();
        $this->assertSame('meu@example.com', $fresh->pix);
        $this->assertSame('(71) 99999-9999', $fresh->whatsapp);
        $this->assertTrue((bool) $fresh->notify_whatsapp);
    }

    public function test_the_two_checkboxes_are_independent_notify_whatsapp_still_falls_to_false_when_missing(): void
    {
        $user = User::factory()->create(['name' => 'Nome', 'email' => 'meu@example.com', 'notify_whatsapp' => true]);
        $user->share_contact = false;
        $user->save();

        // Só `share_contact` vem no pedido: o `notify_whatsapp` ausente segue virando falso (comportamento de sempre) e a
        // opção do compartilhamento segue exatamente o que foi enviado.
        $this->saveProfile($user, ['share_contact' => true])
            ->assertOk()
            ->assertJsonPath('notify_whatsapp', false)
            ->assertJsonPath('share_contact', true);

        $fresh = $user->fresh();
        $this->assertFalse((bool) $fresh->notify_whatsapp);
        $this->assertTrue((bool) $fresh->share_contact);
    }
}
