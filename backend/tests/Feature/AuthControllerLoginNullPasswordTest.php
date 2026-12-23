<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * BL-134: conta criada pelo Google nasce sem senha (`password` nulo). Com `hashing.verify`
 * ligado, `Hash::check($senha, null)` lança `RuntimeException`, e o login respondia 500, o que
 * também denunciava que o e-mail é de uma conta do Google. Precisa ser o mesmo 401 de
 * credenciais inválidas.
 */
class AuthControllerLoginNullPasswordTest extends TestCase
{
    use DatabaseTransactions;

    /** Conta como a do `GoogleAuthController`: verificada e com a senha nula. */
    private function userWithoutPassword(): User
    {
        $user = User::factory()->create();
        // `update` direto no banco: o cast `hashed` do model não pode transformar o nulo.
        User::query()->whereKey($user->id)->update(['password' => null]);

        return $user->refresh();
    }

    public function test_login_of_an_account_without_password_is_a_401_not_a_server_error(): void
    {
        $user = $this->userWithoutPassword();
        $this->assertNull($user->password);

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'qualquer-senha']);

        $response->assertStatus(401);
        $response->assertJson(['error' => 'Não autorizado']);
        $response->assertJsonMissing(['access_token']);
    }

    public function test_the_response_is_the_same_as_for_a_wrong_password(): void
    {
        $withoutPassword = $this->userWithoutPassword();
        $withPassword = User::factory()->create(['password' => Hash::make('senha-correta')]);

        $noPasswordResponse = $this->postJson('/api/login', ['email' => $withoutPassword->email, 'password' => 'errada']);
        $wrongPasswordResponse = $this->postJson('/api/login', ['email' => $withPassword->email, 'password' => 'errada']);

        $this->assertSame(401, $noPasswordResponse->getStatusCode());
        $this->assertSame($wrongPasswordResponse->getStatusCode(), $noPasswordResponse->getStatusCode());
        $this->assertSame($wrongPasswordResponse->getContent(), $noPasswordResponse->getContent());
    }

    public function test_login_with_the_right_password_still_works(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-correta')]);

        $response = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'senha-correta']);

        $response->assertStatus(200);
        $response->assertJsonStructure(['access_token']);
    }
}
