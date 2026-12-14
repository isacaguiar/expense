<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMemberResponsible;
use App\Models\User;
use App\Support\ContactPrivacy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * `GET /api/groups/{id}/members` e a opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" (feature
 * 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-793, rota 1 do specify §2.1). Quem escolheu Não sai sem `pix`
 * e sem `whatsapp`, com `has_pix` dizendo só se há chave (é o que decide o botão "Pagar via Pix"); a escolha em si
 * nunca aparece na lista (D3-B); a própria pessoa vê o que é seu (R6).
 */
class GroupMemberControllerContactPrivacyTest extends TestCase
{
    use DatabaseTransactions;

    private const BRUNO_PIX = 'bruno-pix@example.test';

    private const CARLA_PIX = 'carla-pix@example.test';

    private function person(string $name, bool $shares, ?string $pix, ?string $whatsapp): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->pix = $pix;
        $user->whatsapp = $whatsapp;
        $user->share_contact = $shares;
        $user->save();

        return $user;
    }

    /**
     * Ana (quem pede, escolheu Não), Bruno (Não, com chave), Carla (Sim, com chave), Dino (Não, sem chave) e Eva
     * (Sim, sem chave), todos no mesmo grupo.
     *
     * @return array{group: Group, ana: User, bruno: User, carla: User, dino: User, eva: User}
     */
    private function scenario(): array
    {
        $ana = $this->person('Ana', false, 'ana-pix@example.test', '(71) 90000-0001');
        $bruno = $this->person('Bruno', false, self::BRUNO_PIX, '(71) 90000-0002');
        $carla = $this->person('Carla', true, self::CARLA_PIX, '(71) 90000-0003');
        $dino = $this->person('Dino', false, null, null);
        $eva = $this->person('Eva', true, null, null);

        $group = Group::create(['name' => 'Casa', 'created_by' => $ana->id]);
        $group->members()->attach([$ana->id, $bruno->id, $carla->id, $dino->id, $eva->id]);

        return compact('group', 'ana', 'bruno', 'carla', 'dino', 'eva');
    }

    private function listAs(User $caller, Group $group): TestResponse
    {
        return $this->withToken(auth('api')->login($caller))->getJson("/api/groups/{$group->id}/members");
    }

    /** As linhas da resposta de `$caller`, por id do membro. */
    private function rowsSeenBy(User $caller, Group $group): array
    {
        $response = $this->listAs($caller, $group)->assertOk();

        return collect($response->json())->keyBy('id')->all();
    }

    public function test_a_member_who_chose_no_comes_without_pix_and_whatsapp_but_with_has_pix(): void
    {
        ['group' => $group, 'ana' => $ana, 'bruno' => $bruno] = $this->scenario();

        $row = $this->rowsSeenBy($ana, $group)[$bruno->id];

        $this->assertArrayNotHasKey('pix', $row);
        $this->assertArrayNotHasKey('whatsapp', $row);
        $this->assertTrue($row['has_pix']);
    }

    public function test_a_member_who_shares_comes_with_the_whole_contact(): void
    {
        ['group' => $group, 'ana' => $ana, 'carla' => $carla] = $this->scenario();

        $row = $this->rowsSeenBy($ana, $group)[$carla->id];

        $this->assertSame(self::CARLA_PIX, $row['pix']);
        $this->assertSame('(71) 90000-0003', $row['whatsapp']);
        $this->assertTrue($row['has_pix']);
    }

    public function test_has_pix_is_false_for_whoever_has_no_key_whatever_the_choice(): void
    {
        ['group' => $group, 'ana' => $ana, 'dino' => $dino, 'eva' => $eva] = $this->scenario();

        $rows = $this->rowsSeenBy($ana, $group);

        // Dino escolheu Não e não tem chave: nada de contato, e nada a pagar por Pix.
        $this->assertFalse($rows[$dino->id]['has_pix']);
        $this->assertArrayNotHasKey('pix', $rows[$dino->id]);
        // Eva escolheu Sim e não tem chave: o campo vem, nulo, como sempre veio.
        $this->assertFalse($rows[$eva->id]['has_pix']);
        $this->assertArrayHasKey('pix', $rows[$eva->id]);
        $this->assertNull($rows[$eva->id]['pix']);
    }

    public function test_the_choice_itself_is_never_listed(): void
    {
        ['group' => $group, 'ana' => $ana] = $this->scenario();

        foreach ($this->rowsSeenBy($ana, $group) as $row) {
            $this->assertArrayNotHasKey('share_contact', $row);
        }
    }

    public function test_what_is_not_contact_stays_for_a_member_who_chose_no(): void
    {
        ['group' => $group, 'ana' => $ana, 'bruno' => $bruno, 'carla' => $carla] = $this->scenario();
        GroupMemberResponsible::create([
            'group_id' => $group->id,
            'user_id' => $bruno->id,
            'responsible_user_id' => $carla->id,
        ]);

        $row = $this->rowsSeenBy($ana, $group)[$bruno->id];

        $this->assertSame('Bruno', $row['name']);
        $this->assertSame($bruno->email, $row['email']);
        $this->assertArrayHasKey('avatar_url', $row);
        $this->assertSame([['id' => $carla->id, 'name' => 'Carla']], $row['responsibles']);
    }

    public function test_the_caller_sees_their_own_contact_even_after_choosing_no(): void
    {
        ['group' => $group, 'ana' => $ana] = $this->scenario();

        $row = $this->rowsSeenBy($ana, $group)[$ana->id];

        $this->assertSame('ana-pix@example.test', $row['pix']);
        $this->assertSame('(71) 90000-0001', $row['whatsapp']);
        $this->assertTrue($row['has_pix']);
    }

    public function test_a_member_who_chose_no_sees_their_own_contact_and_the_contact_of_those_who_share(): void
    {
        ['group' => $group, 'bruno' => $bruno, 'carla' => $carla, 'ana' => $ana] = $this->scenario();

        $rows = $this->rowsSeenBy($bruno, $group);

        $this->assertSame(self::BRUNO_PIX, $rows[$bruno->id]['pix']);
        $this->assertSame(self::CARLA_PIX, $rows[$carla->id]['pix']);
        // Ana também escolheu Não: Bruno não vê o contato dela.
        $this->assertArrayNotHasKey('pix', $rows[$ana->id]);
        $this->assertArrayNotHasKey('whatsapp', $rows[$ana->id]);
    }

    public function test_every_key_of_a_member_is_one_the_privacy_rule_knows(): void
    {
        ['group' => $group, 'ana' => $ana] = $this->scenario();
        $allowed = array_merge(
            ContactPrivacy::VISIBLE_TO_MEMBERS,
            ContactPrivacy::CONTACT,
            ['has_pix', 'responsibles', 'pivot'],
        );

        foreach ($this->rowsSeenBy($ana, $group) as $row) {
            $this->assertSame([], array_values(array_diff(array_keys($row), $allowed)));
        }
    }

    public function test_it_runs_the_same_number_of_queries_with_one_and_with_three_who_chose_no(): void
    {
        $caller = $this->person('Quem pede', true, null, null);
        $withOne = Group::create(['name' => 'Um', 'created_by' => $caller->id]);
        $withThree = Group::create(['name' => 'Três', 'created_by' => $caller->id]);
        $withOne->members()->attach([$caller->id, $this->person('A', false, 'a@example.test', '(71) 90000-0011')->id]);
        $withThree->members()->attach([
            $caller->id,
            $this->person('B', false, 'b@example.test', '(71) 90000-0012')->id,
            $this->person('C', false, 'c@example.test', '(71) 90000-0013')->id,
            $this->person('D', false, 'd@example.test', '(71) 90000-0014')->id,
        ]);

        $token = auth('api')->login($caller);
        // Aquece o que é cacheado na primeira requisição, fora da contagem.
        $this->withToken($token)->getJson("/api/groups/{$withOne->id}/members")->assertOk();

        $count = function (Group $group) use ($token): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->withToken($token)->getJson("/api/groups/{$group->id}/members")->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count($withOne), $count($withThree));
    }
}
