<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsPurchaseScenarios;
use Tests\TestCase;

/**
 * `payers` de `GET /api/expenses/{id}` e da resposta de `PUT /api/expenses/{id}` e a opção "mostrar meu Pix e WhatsApp
 * aos membros dos meus grupos" (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-794, rota 2 do specify
 * §2.1). As duas respostas serializam o `User` inteiro de cada participante: quem escolheu Não sai sem `pix` e sem
 * `whatsapp`, mas com `id`, `name` e `email`; quem saiu do grupo segue só com `id` e `name` (item 086, R12), e a opção
 * só restringe mais, nunca libera.
 */
class ExpenseControllerContactPrivacyTest extends TestCase
{
    use BuildsPurchaseScenarios;
    use DatabaseTransactions;

    private const ANA_PIX = 'ana-pix@example.test';

    private const BRUNO_PIX = 'bruno-pix@example.test';

    private const CARLA_PIX = 'carla-pix@example.test';

    private const EVA_PIX = 'eva-pix@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        // closing_day nulo → competência = mês calendário; despesa de 2026-10-05 está no ciclo aberto.
        Carbon::setTestNow('2026-10-15 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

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
     * Despesa À Vista de 90 da Ana (criadora e credora, escolheu Não), dividida com Bruno (Não), Carla (Sim) e Eva (Sim,
     * mas já fora do grupo quando a despesa é lida).
     *
     * @return array{group: Group, ana: User, bruno: User, carla: User, eva: User, expense: Expense}
     */
    private function expenseWithMixedChoices(): array
    {
        $group = Group::create(['name' => 'Casa', 'closing_day' => null]);
        $ana = $this->person('Ana', false, self::ANA_PIX, '(71) 90000-0001');
        $bruno = $this->person('Bruno', false, self::BRUNO_PIX, '(71) 90000-0002');
        $carla = $this->person('Carla', true, self::CARLA_PIX, '(71) 90000-0003');
        $eva = $this->person('Eva', true, self::EVA_PIX, '(71) 90000-0004');
        $group->members()->attach([$ana->id, $bruno->id, $carla->id, $eva->id]);

        $expense = $this->makePurchase($group, $ana, [$ana, $bruno, $carla, $eva], 'IN_CASH', 90.00, '2026-10-05');
        $group->members()->detach($eva->id);

        return compact('group', 'ana', 'bruno', 'carla', 'eva', 'expense');
    }

    private function showAs(User $viewer, Expense $expense)
    {
        return $this->withToken(auth('api')->login($viewer))->getJson("/api/expenses/{$expense->id}");
    }

    private function updateAs(User $editor, Expense $expense)
    {
        return $this->withToken(auth('api')->login($editor))->putJson("/api/expenses/{$expense->id}", ['description' => 'Editada']);
    }

    /** `payers` da resposta, indexados pelo id do participante. */
    private function payersById($response): array
    {
        return collect($response->assertOk()->json('payers'))->keyBy('id')->all();
    }

    /** As duas respostas que carregam `payers`, para cada caso valer nas duas. */
    private function bothResponses(User $viewer, Expense $expense): array
    {
        return [
            'show' => $this->payersById($this->showAs($viewer, $expense)),
            'update' => $this->payersById($this->updateAs($viewer, $expense)),
        ];
    }

    public function test_a_payer_who_chose_no_comes_without_pix_and_whatsapp_but_with_id_name_and_email(): void
    {
        ['ana' => $ana, 'bruno' => $bruno, 'expense' => $expense] = $this->expenseWithMixedChoices();

        foreach ($this->bothResponses($ana, $expense) as $which => $payers) {
            $row = $payers[$bruno->id];

            $this->assertArrayNotHasKey('pix', $row, "$which: o Pix de quem escolheu Não saiu");
            $this->assertArrayNotHasKey('whatsapp', $row, "$which: o WhatsApp de quem escolheu Não saiu");
            $this->assertSame($bruno->id, $row['id']);
            $this->assertSame('Bruno', $row['name']);
            $this->assertSame($bruno->email, $row['email']);
        }
    }

    public function test_a_payer_who_shares_comes_with_the_whole_contact(): void
    {
        ['ana' => $ana, 'carla' => $carla, 'expense' => $expense] = $this->expenseWithMixedChoices();

        foreach ($this->bothResponses($ana, $expense) as $which => $payers) {
            $this->assertSame(self::CARLA_PIX, $payers[$carla->id]['pix'], $which);
            $this->assertSame('(71) 90000-0003', $payers[$carla->id]['whatsapp'], $which);
            $this->assertSame($carla->email, $payers[$carla->id]['email'], $which);
        }
    }

    public function test_the_payer_who_asks_sees_their_own_contact_even_after_choosing_no(): void
    {
        ['ana' => $ana, 'bruno' => $bruno, 'carla' => $carla, 'expense' => $expense] = $this->expenseWithMixedChoices();

        foreach ($this->bothResponses($ana, $expense) as $which => $payers) {
            $this->assertSame(self::ANA_PIX, $payers[$ana->id]['pix'], "$which: Ana vê o próprio Pix");
            $this->assertSame('(71) 90000-0001', $payers[$ana->id]['whatsapp'], "$which: Ana vê o próprio WhatsApp");
        }

        // Bruno também escolheu Não: o que vale para ele é o mesmo, e ele não vê o contato da Ana.
        $seenByBruno = $this->payersById($this->showAs($bruno, $expense));
        $this->assertSame(self::BRUNO_PIX, $seenByBruno[$bruno->id]['pix']);
        $this->assertSame(self::CARLA_PIX, $seenByBruno[$carla->id]['pix']);
        $this->assertArrayNotHasKey('pix', $seenByBruno[$ana->id]);
    }

    public function test_the_choice_itself_is_never_in_the_payers(): void
    {
        ['ana' => $ana, 'expense' => $expense] = $this->expenseWithMixedChoices();

        foreach ($this->bothResponses($ana, $expense) as $which => $payers) {
            foreach ($payers as $row) {
                $this->assertArrayNotHasKey('share_contact', $row, $which);
            }
        }
    }

    public function test_who_left_the_group_keeps_only_id_and_name_even_after_choosing_to_share(): void
    {
        ['ana' => $ana, 'eva' => $eva, 'expense' => $expense] = $this->expenseWithMixedChoices();

        foreach ($this->bothResponses($ana, $expense) as $which => $payers) {
            $this->assertSame(['id' => $eva->id, 'name' => 'Eva'], collect($payers[$eva->id])->only(['id', 'name', 'email', 'pix', 'whatsapp'])->all(), $which);
            $this->assertStringNotContainsString(self::EVA_PIX, json_encode($payers[$eva->id]), $which);
        }
    }

    public function test_it_runs_the_same_number_of_queries_with_one_and_with_three_who_chose_no(): void
    {
        $group = Group::create(['name' => 'Casa', 'closing_day' => null]);
        $editor = $this->person('Quem edita', true, null, null);
        $one = $this->person('A', false, 'a@example.test', '(71) 90000-0011');
        $three = [
            $this->person('B', false, 'b@example.test', '(71) 90000-0012'),
            $this->person('C', false, 'c@example.test', '(71) 90000-0013'),
            $this->person('D', false, 'd@example.test', '(71) 90000-0014'),
        ];
        $group->members()->attach([$editor->id, $one->id, ...array_map(fn (User $u) => $u->id, $three)]);

        $withOne = $this->makePurchase($group, $editor, [$editor, $one], 'IN_CASH', 30.00, '2026-10-05');
        $withThree = $this->makePurchase($group, $editor, [$editor, ...$three], 'IN_CASH', 30.00, '2026-10-06');

        // Aquece o que é cacheado na primeira requisição, fora da contagem.
        $this->showAs($editor, $withOne)->assertOk();
        $token = auth('api')->login($editor);

        $queriesOf = function (callable $run): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $run();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $show = fn (Expense $e) => $queriesOf(fn () => $this->withToken($token)->getJson("/api/expenses/{$e->id}")->assertOk());
        $update = fn (Expense $e) => $queriesOf(fn () => $this->withToken($token)->putJson("/api/expenses/{$e->id}", ['description' => 'Editada'])->assertOk());

        $this->assertSame($show($withOne), $show($withThree));
        $this->assertSame($update($withOne), $update($withThree));
    }
}
