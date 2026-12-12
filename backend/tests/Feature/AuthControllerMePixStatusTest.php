<?php

namespace Tests\Feature;

use App\Http\Controllers\GroupController;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * `GET /api/me` devolve `pix_status` (`none`, `ok` ou `invalid`), calculado a cada chamada a partir da chave gravada:
 * é o que alimenta o aviso do topo (feature 20261211-chave-pix-tipada-e-crc, TASK-755). Campo aditivo: o que `/me`
 * já devolvia continua lá (Constitution §4.1).
 */
class AuthControllerMePixStatusTest extends TestCase
{
    use DatabaseTransactions;

    private function tokenFor(User $user): string
    {
        return auth('api')->login($user);
    }

    /** @return array<string, array{?string, string}> */
    public static function storedKeysAndTheirStatus(): array
    {
        return [
            'sem chave (null)' => [null, 'none'],
            'chave vazia' => ['', 'none'],
            'chave só com espaços' => ['   ', 'none'],
            'CPF' => ['52998224725', 'ok'],
            'CNPJ' => ['11222333000181', 'ok'],
            'celular' => ['+5571999999999', 'ok'],
            'e-mail' => ['ana@example.com', 'ok'],
            'e-mail antigo com maiúsculas' => ['Ana@Example.COM', 'ok'],
            'chave aleatória' => ['123e4567-e89b-12d3-a456-426614174000', 'ok'],
            'texto livre' => ['minha chave pix', 'invalid'],
            '11 dígitos de celular sem o +55' => ['71999999999', 'invalid'],
            'CPF com pontuação' => ['529.982.247-25', 'invalid'],
            'celular com máscara' => ['(71) 99999-9999', 'invalid'],
        ];
    }

    /** @dataProvider storedKeysAndTheirStatus */
    public function test_me_exposes_the_pix_status_of_the_stored_key(?string $stored, string $status): void
    {
        $user = User::factory()->create(['pix' => $stored]);

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/me');

        $response->assertStatus(200)->assertJsonPath('pix_status', $status);
    }

    public function test_me_keeps_every_field_it_already_returned(): void
    {
        $user = User::factory()->create(['pix' => 'ana@example.com']);

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/me');

        $response->assertStatus(200)
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('pix', 'ana@example.com')
            ->assertJsonPath('max_groups_per_user', GroupController::MAX_GROUPS_CREATED_PER_USER)
            ->assertJsonPath('pix_status', 'ok');
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
    }
}
