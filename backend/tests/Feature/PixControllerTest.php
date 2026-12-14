<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PixControllerTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * O middleware jwt.auth faz o parse do token direto da requisição, então
     * actingAs() não basta aqui — precisa de um Bearer token de verdade.
     */
    private function tokenFor(User $user): string
    {
        return auth('api')->login($user);
    }

    public function test_generate_pix_requires_authentication(): void
    {
        $response = $this->getJson('/api/pix/generate');

        $response->assertStatus(401);
    }

    public function test_user_can_generate_own_pix(): void
    {
        $user = User::factory()->create();
        $user->pix = 'chave-pix@example.com';
        $user->save();

        $response = $this->withToken($this->tokenFor($user))
            ->getJson('/api/pix/generate?email='.$user->email.'&valor=10.00');

        $response->assertStatus(200)
            ->assertJsonStructure(['qrcode', 'copiacola']);
    }

    public function test_user_can_generate_pix_of_group_member(): void
    {
        $author = User::factory()->create();
        $target = User::factory()->create();
        $target->pix = 'chave-pix@example.com';
        $target->save();

        $group = Group::create(['name' => 'Grupo de teste']);
        $group->members()->attach([$author->id, $target->id]);

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(200)
            ->assertJsonStructure(['qrcode', 'copiacola']);
    }

    public function test_user_cannot_generate_pix_of_stranger(): void
    {
        $author = User::factory()->create();
        $stranger = User::factory()->create();
        $stranger->pix = 'chave-pix@example.com';
        $stranger->save();

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$stranger->email.'&valor=10.00');

        $response->assertStatus(403);
    }

    private function memberWithPix(?string $pix, string $name = 'Bruno Recebedor'): array
    {
        $author = User::factory()->create();
        $target = User::factory()->create(['name' => $name, 'pix' => $pix]);

        $group = Group::create(['name' => 'Grupo de teste']);
        $group->members()->attach([$author->id, $target->id]);

        return [$author, $target];
    }

    /** @return array<string, array{string}> */
    public static function invalidPixKeys(): array
    {
        return [
            'texto livre' => ['minha chave pix'],
            'CPF com pontuação' => ['529.982.247-25'],
            'CPF com dígito verificador errado' => ['52998224726'],
            'celular com máscara' => ['(71) 99999-9999'],
        ];
    }

    /** @dataProvider invalidPixKeys */
    public function test_pix_of_a_member_with_an_invalid_key_is_refused_with_their_name(string $key): void
    {
        [$author, $target] = $this->memberWithPix($key);

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(422)
            ->assertExactJson(['message' => 'A chave Pix de Bruno Recebedor parece inválida. Peça para revisar a chave no perfil.']);
        $response->assertJsonMissingPath('qrcode');
        $response->assertJsonMissingPath('copiacola');
    }

    /** @dataProvider invalidPixKeys */
    public function test_own_pix_with_an_invalid_key_is_refused_asking_to_fix_the_profile(string $key): void
    {
        $user = User::factory()->create(['pix' => $key]);

        $response = $this->withToken($this->tokenFor($user))
            ->getJson('/api/pix/generate?email='.$user->email.'&valor=10.00');

        $response->assertStatus(422)
            ->assertExactJson(['message' => 'Sua chave Pix parece inválida. Atualize no seu perfil.']);
    }

    public function test_pix_of_a_stranger_with_an_invalid_key_is_still_forbidden_not_unprocessable(): void
    {
        // A ordem é 403, 400, 422: quem não tem acesso não descobre se a chave do outro é válida.
        $author = User::factory()->create();
        $stranger = User::factory()->create(['pix' => 'minha chave pix']);

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$stranger->email.'&valor=10.00');

        $response->assertStatus(403);
    }

    /** @return array<string, array{?string}> */
    public static function emptyPixValues(): array
    {
        return ['null' => [null], 'vazia' => [''], 'só espaços' => ['   ']];
    }

    /** @dataProvider emptyPixValues */
    public function test_pix_of_a_member_without_a_key_is_still_a_bad_request(?string $empty): void
    {
        [$author, $target] = $this->memberWithPix($empty);

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(400)->assertExactJson(['message' => 'Usuário não tem chave Pix.']);
    }

    public function test_an_old_email_key_saved_with_uppercase_generates_the_code_with_the_lowercase_key(): void
    {
        [$author, $target] = $this->memberWithPix('Ana@Example.COM');

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(200);
        $code = $response->json('copiacola');
        $this->assertStringContainsString('0014br.gov.bcb.pix0115ana@example.com', $code);
        $this->assertStringNotContainsString('Ana@Example.COM', $code);
    }

    public function test_a_70_character_email_key_generates_a_valid_code_without_the_description(): void
    {
        $key = str_repeat('a', 58).'@example.com';
        $this->assertSame(70, strlen($key));
        [$author, $target] = $this->memberWithPix($key);

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(200)->assertJsonStructure(['qrcode', 'copiacola']);
        $code = $response->json('copiacola');
        // Campo 26 com 18 (gui) + 4 + 70 (chave) = 92 caracteres, sem o `02` da descrição (D4-A), e o CRC com 4 caracteres.
        $this->assertStringContainsString('2692'.'0014br.gov.bcb.pix0170'.$key.'5204', $code);
        $this->assertStringNotContainsString('Pagamento via Pix', $code);
        $this->assertMatchesRegularExpression('/6304[0-9A-F]{4}$/', $code);
    }

    public function test_a_valid_key_of_each_type_generates_a_pix(): void
    {
        foreach (['52998224725', '11222333000181', '+5571999999999', 'ana@example.com', '123e4567-e89b-12d3-a456-426614174000'] as $key) {
            $user = User::factory()->create(['pix' => $key]);

            $response = $this->withToken($this->tokenFor($user))
                ->getJson('/api/pix/generate?email='.$user->email.'&valor=10.00');

            $response->assertStatus(200);
            $this->assertStringContainsString(sprintf('01%02d%s', strlen($key), $key), $response->json('copiacola'));
        }
    }

    // --- a opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" não muda a geração (feature
    // 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-799, decisão D2-A) ---
    // Quem vai pagar precisa do código, e a chave só aparece DENTRO dele, no momento do pagamento. Por isso a rota segue
    // gerando para qualquer um que divida grupo com a pessoa, tenha ela escolhido Sim ou Não; o `PixController` não muda.

    private function pixField(string $key): string
    {
        return sprintf('0014br.gov.bcb.pix01%02d%s', strlen($key), $key);
    }

    private function memberWhoChoseNo(string $pix): array
    {
        [$author, $target] = $this->memberWithPix($pix);
        $target->share_contact = false;
        $target->save();

        return [$author, $target];
    }

    public function test_a_group_mate_still_gets_the_pix_of_a_member_who_chose_no(): void
    {
        [$author, $target] = $this->memberWhoChoseNo('bruno.pix@example.com');

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(200)->assertJsonStructure(['qrcode', 'copiacola']);
        $this->assertStringContainsString($this->pixField('bruno.pix@example.com'), $response->json('copiacola'));
    }

    public function test_the_code_is_the_same_whether_the_member_chose_yes_or_no(): void
    {
        foreach ([true, false] as $shares) {
            [$author, $target] = $this->memberWithPix('ana.pix@example.com');
            $target->share_contact = $shares;
            $target->save();

            $response = $this->withToken($this->tokenFor($author))
                ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

            $response->assertStatus(200);
            $this->assertStringContainsString($this->pixField('ana.pix@example.com'), $response->json('copiacola'), 'escolha: '.($shares ? 'Sim' : 'Não'));
        }
    }

    public function test_a_stranger_is_still_forbidden_from_a_member_who_chose_no(): void
    {
        $stranger = User::factory()->create();
        $target = User::factory()->create(['pix' => 'bruno.pix@example.com']);
        $target->share_contact = false;
        $target->save();

        $response = $this->withToken($this->tokenFor($stranger))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00');

        $response->assertStatus(403);
        $this->assertStringNotContainsString('bruno.pix@example.com', $response->getContent());
    }

    public function test_a_person_who_chose_no_still_generates_their_own_pix(): void
    {
        $user = User::factory()->create(['pix' => 'bruno.pix@example.com']);
        $user->share_contact = false;
        $user->save();

        $response = $this->withToken($this->tokenFor($user))
            ->getJson('/api/pix/generate?email='.$user->email.'&valor=10.00');

        $response->assertStatus(200);
        $this->assertStringContainsString($this->pixField('bruno.pix@example.com'), $response->json('copiacola'));
    }

    public function test_the_key_appears_only_inside_the_code_and_the_response_gains_no_field(): void
    {
        [$author, $target] = $this->memberWhoChoseNo('bruno.pix@example.com');

        $response = $this->withToken($this->tokenFor($author))
            ->getJson('/api/pix/generate?email='.$target->email.'&valor=10.00')
            ->assertStatus(200);

        $this->assertSame(['copiacola', 'qrcode'], collect($response->json())->keys()->sort()->values()->all());
    }
}
