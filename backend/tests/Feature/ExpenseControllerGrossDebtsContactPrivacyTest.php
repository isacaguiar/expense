<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPurchaseScenarios;
use Tests\TestCase;

/**
 * Os saldos do grupo (`GET /api/groups/{id}/expenses/gross-debts`) e a opção "mostrar meu Pix e WhatsApp aos membros dos
 * meus grupos" (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-795, rota 3 do specify §2.1). O credor
 * de cada saldo leva e-mail e Pix, e o Pix decide o botão "Pagar via Pix": com Não ele sai `null`, e o novo `has_pix`
 * diz só se há chave, para o botão continuar valendo. O credor que saiu do grupo segue sem contato (item 086, R12).
 */
class ExpenseControllerGrossDebtsContactPrivacyTest extends TestCase
{
    use BuildsPurchaseScenarios;
    use DatabaseTransactions;

    private const BRUNO_PIX = 'bruno-pix@example.test';

    private const CARLA_PIX = 'carla-pix@example.test';

    private const FRED_PIX = 'fred-pix@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        // closing_day nulo → competência = mês calendário; despesas de outubro estão no ciclo aberto.
        Carbon::setTestNow('2026-10-15 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function person(string $name, bool $shares, ?string $pix): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->pix = $pix;
        $user->share_contact = $shares;
        $user->save();

        return $user;
    }

    /**
     * Ana deve a cinco credores, um por despesa: Bruno (escolheu Não, com chave), Carla (Sim, com chave), Dino (Não, sem
     * chave), Eva (Sim, sem chave) e Fred (Sim, com chave, mas já fora do grupo quando os saldos são lidos).
     *
     * @return array{group: Group, ana: User, bruno: User, carla: User, dino: User, eva: User, fred: User}
     */
    private function scenario(): array
    {
        $group = Group::create(['name' => 'Casa', 'closing_day' => null]);
        $ana = $this->person('Ana', false, 'ana-pix@example.test');
        $bruno = $this->person('Bruno', false, self::BRUNO_PIX);
        $carla = $this->person('Carla', true, self::CARLA_PIX);
        $dino = $this->person('Dino', false, null);
        $eva = $this->person('Eva', true, null);
        $fred = $this->person('Fred', true, self::FRED_PIX);
        $group->members()->attach([$ana->id, $bruno->id, $carla->id, $dino->id, $eva->id, $fred->id]);

        foreach ([$bruno, $carla, $dino, $eva, $fred] as $i => $creditor) {
            $this->makePurchase($group, $creditor, [$creditor, $ana], 'IN_CASH', 60.00, '2026-10-0'.($i + 1));
        }
        $group->members()->detach($fred->id);

        return compact('group', 'ana', 'bruno', 'carla', 'dino', 'eva', 'fred');
    }

    /** O `creditor` de cada saldo da resposta de `$viewer`, por id do credor. */
    private function creditorsSeenBy(User $viewer, Group $group): array
    {
        $response = $this->withToken(auth('api')->login($viewer))->getJson("/api/groups/{$group->id}/expenses/gross-debts")->assertOk();

        return collect($response->json('creditors'))->pluck('creditor')->keyBy('id')->all();
    }

    public function test_a_creditor_who_chose_no_comes_with_a_null_pix_and_has_pix_true(): void
    {
        ['group' => $group, 'ana' => $ana, 'bruno' => $bruno] = $this->scenario();

        $row = $this->creditorsSeenBy($ana, $group)[$bruno->id];

        $this->assertNull($row['pix']);
        $this->assertTrue($row['has_pix']);
        $this->assertSame($bruno->email, $row['email']);
        $this->assertSame(['email', 'has_pix', 'id', 'name', 'pix'], collect($row)->keys()->sort()->values()->all());
    }

    public function test_a_creditor_who_shares_comes_with_the_key_and_has_pix_true(): void
    {
        ['group' => $group, 'ana' => $ana, 'carla' => $carla] = $this->scenario();

        $row = $this->creditorsSeenBy($ana, $group)[$carla->id];

        $this->assertSame(self::CARLA_PIX, $row['pix']);
        $this->assertTrue($row['has_pix']);
    }

    public function test_has_pix_is_false_for_a_creditor_without_a_key_whatever_the_choice(): void
    {
        ['group' => $group, 'ana' => $ana, 'dino' => $dino, 'eva' => $eva] = $this->scenario();

        $rows = $this->creditorsSeenBy($ana, $group);

        foreach ([$dino, $eva] as $creditor) {
            $this->assertNull($rows[$creditor->id]['pix']);
            $this->assertFalse($rows[$creditor->id]['has_pix']);
        }
    }

    public function test_a_creditor_who_left_the_group_keeps_no_contact_even_after_choosing_to_share(): void
    {
        ['group' => $group, 'ana' => $ana, 'fred' => $fred] = $this->scenario();

        $row = $this->creditorsSeenBy($ana, $group)[$fred->id];

        $this->assertSame('Fred', $row['name']);
        $this->assertNull($row['email']);
        $this->assertNull($row['pix']);
        $this->assertFalse($row['has_pix']);
    }

    public function test_the_creditor_who_asks_sees_their_own_pix_even_after_choosing_no(): void
    {
        ['group' => $group, 'ana' => $ana, 'bruno' => $bruno, 'carla' => $carla] = $this->scenario();
        // Ana também passa a ser credora de uma despesa (e escolheu Não, como o Bruno).
        $this->makePurchase($group, $ana, [$ana, $bruno], 'IN_CASH', 40.00, '2026-10-07');

        $rows = $this->creditorsSeenBy($bruno, $group);

        $this->assertSame(self::BRUNO_PIX, $rows[$bruno->id]['pix'], 'Bruno, que pede, vê o próprio Pix');
        $this->assertSame(self::CARLA_PIX, $rows[$carla->id]['pix'], 'Carla compartilha');
        $this->assertNull($rows[$ana->id]['pix'], 'Ana escolheu Não: Bruno não vê o Pix dela');
        $this->assertTrue($rows[$ana->id]['has_pix']);
    }

    public function test_it_runs_the_same_number_of_queries_with_one_and_with_three_creditors_who_chose_no(): void
    {
        $caller = $this->person('Quem pede', true, null);
        $groupOne = Group::create(['name' => 'Um', 'closing_day' => null]);
        $groupThree = Group::create(['name' => 'Três', 'closing_day' => null]);
        $one = $this->person('A', false, 'a@example.test');
        $three = [
            $this->person('B', false, 'b@example.test'),
            $this->person('C', false, 'c@example.test'),
            $this->person('D', false, 'd@example.test'),
        ];
        $groupOne->members()->attach([$caller->id, $one->id]);
        $groupThree->members()->attach([$caller->id, ...array_map(fn (User $u) => $u->id, $three)]);
        $this->makePurchase($groupOne, $one, [$one, $caller], 'IN_CASH', 30.00, '2026-10-05');
        foreach ($three as $i => $creditor) {
            $this->makePurchase($groupThree, $creditor, [$creditor, $caller], 'IN_CASH', 30.00, '2026-10-0'.($i + 5));
        }

        $token = auth('api')->login($caller);
        // Aquece o que é cacheado na primeira requisição, fora da contagem.
        $this->withToken($token)->getJson("/api/groups/{$groupOne->id}/expenses/gross-debts")->assertOk();

        $count = function (Group $group) use ($token): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->withToken($token)->getJson("/api/groups/{$group->id}/expenses/gross-debts")->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count($groupOne), $count($groupThree));
    }
}
