<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\PersonalExpense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Regressão da jornada inteira de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, item 170), a mesma
 * que a validação local percorreu na tela: ver o mês, filtrar, classificar uma cota de grupo, criar, editar e
 * excluir um lançamento privado, e conferir que a outra pessoa do grupo e quem não tem grupo não enxergam nada
 * disso. Cada passo confere o total e os subtotais, para que um passo que quebre o fechamento
 * (soma dos subtotais = total) apareça aqui e não só na tela.
 *
 * "Agora" é 15/12/2026, congelado: a janela de 1 minuto do limitador não vira durante o teste.
 */
class MySpendingJourneyTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    private User $carla;

    private Group $casa;

    private Group $viagem;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15');

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->carla = User::factory()->create();
        $this->casa = $this->groupWithBoth('Casa');
        $this->viagem = $this->groupWithBoth('Viagem');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function groupWithBoth(string $name): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $this->ana->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);

        return $group;
    }

    private function groupExpense(Group $group, string $description, float $total, string $date): Expense
    {
        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => $description,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $this->ana->id,
            'user_payer_id' => $this->ana->id,
            'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

        return $expense;
    }

    private function api(User $user, string $method, string $uri, array $body = [])
    {
        return $this->withToken(auth('api')->login($user))->json($method, '/api/'.$uri, $body);
    }

    /**
     * Confere o total e que os subtotais por categoria fecham com ele, em reais com 2 casas.
     */
    private function assertMonth(User $user, float $total, int $items, string $query = ''): array
    {
        $response = $this->api($user, 'GET', 'me/spending?month=2026-12'.$query)->assertOk();

        $this->assertEqualsWithDelta($total, $response->json('total'), 0.001);
        $this->assertSame($items, $response->json('total_items'));
        $this->assertEqualsWithDelta($total, array_sum(array_column($response->json('by_category'), 'total')), 0.001);

        return $response->json();
    }

    public function test_the_whole_journey_keeps_totals_consistent_and_private(): void
    {
        $mercado = $this->groupExpense($this->casa, 'Mercado', 200, '2026-12-03');
        $this->groupExpense($this->casa, 'Conta de luz', 150, '2026-12-05');
        $hotel = $this->groupExpense($this->viagem, 'Hotel', 480, '2026-12-02');
        $this->groupExpense($this->viagem, 'Passeio de barco', 160, '2026-12-04');
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'description' => 'Padaria', 'date' => '2026-12-02', 'amount' => 18.5, 'category' => 'food']);
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'description' => 'Cinema', 'date' => '2026-12-05', 'amount' => 60, 'category' => null]);

        // 1. O mês da Ana: cotas 100 + 75 + 240 + 80 e os dois lançamentos privados.
        $this->assertMonth($this->ana, 573.5, 6);

        // 2. Filtro por origem: só a Viagem (240 + 80), e os subtotais seguem fechando com o total.
        $this->assertMonth($this->ana, 320, 2, '&origin=group:'.$this->viagem->id);

        // 3. Classificar o Hotel como Moradia move 240 de "Categoria não informada" para "housing", sem mudar o total.
        $this->api($this->ana, 'PUT', 'me/spending/classifications/'.$hotel->id, ['category' => 'housing'])->assertOk();
        $month = $this->assertMonth($this->ana, 573.5, 6);
        $byCategory = collect($month['by_category'])->keyBy('category');
        $this->assertEqualsWithDelta(240, $byCategory['housing']['total'], 0.001);
        $this->assertEqualsWithDelta(18.5, $byCategory['food']['total'], 0.001);

        // 4. Criar: o total sobe o valor do lançamento e ele entra na lista.
        $created = $this->api($this->ana, 'POST', 'me/personal-expenses', ['description' => 'Teste', 'date' => '2026-12-10', 'amount' => 33.33])->assertCreated();
        $personalId = $created->json('personal_id');
        $this->assertMonth($this->ana, 606.83, 7);

        // 5. Editar: o novo valor substitui o antigo, não soma.
        $this->api($this->ana, 'PUT', 'me/personal-expenses/'.$personalId, ['description' => 'Teste', 'date' => '2026-12-10', 'amount' => 40])->assertOk();
        $this->assertMonth($this->ana, 613.5, 7);

        // 6. Excluir: volta ao total do passo 3, e o lançamento não reaparece.
        $this->api($this->ana, 'DELETE', 'me/personal-expenses/'.$personalId)->assertOk();
        $month = $this->assertMonth($this->ana, 573.5, 6);
        $this->assertNotContains('Teste', array_column($month['items'], 'description'));
        // A exclusão é lógica (Constitution, regra 5): a linha fica, marcada, e só some da visão.
        $this->assertDatabaseHas('ex_personal_expenses', ['id' => $personalId, 'deleted' => true]);

        // 7. Remover a classificação devolve o Hotel a "Categoria não informada".
        $this->api($this->ana, 'PUT', 'me/spending/classifications/'.$hotel->id, ['category' => null])->assertOk();
        $month = $this->assertMonth($this->ana, 573.5, 6);
        $this->assertArrayNotHasKey('housing', collect($month['by_category'])->keyBy('category')->all());

        // 8. O Bruno, no mesmo grupo, vê só as cotas dele: nada dos lançamentos privados da Ana, e nunca a
        //    categoria que ela deu (ela classificou o Hotel no passo 3, ainda que depois tenha removido).
        $this->api($this->ana, 'PUT', 'me/spending/classifications/'.$mercado->id, ['category' => 'food'])->assertOk();
        $bruno = $this->assertMonth($this->bruno, 495, 4);
        $this->assertEqualsWithDelta(495, collect($bruno['by_category'])->firstWhere('category', 'none')['total'], 0.001);
        $this->assertSame(['shared'], array_values(array_unique(array_column($bruno['items'], 'kind'))));
        $this->assertNotContains('Padaria', array_column($bruno['items'], 'description'));
        $this->assertSame([null], array_values(array_unique(array_column($bruno['items'], 'category'))));

        // 9. E o Bruno não consegue mexer no lançamento privado da Ana: mesmo 404 de um id inexistente.
        $anaItem = PersonalExpense::where('user_id', $this->ana->id)->where('description', 'Cinema')->firstOrFail();
        $this->api($this->bruno, 'PUT', 'me/personal-expenses/'.$anaItem->id, ['description' => 'X', 'date' => '2026-12-10', 'amount' => 1])->assertNotFound();
        $this->api($this->bruno, 'DELETE', 'me/personal-expenses/'.$anaItem->id)->assertNotFound();
        $this->assertDatabaseHas('ex_personal_expenses', ['id' => $anaItem->id, 'description' => 'Cinema', 'deleted' => false]);

        // 10. A Carla, sem grupo e sem lançamento, vê o mês vazio, não um erro.
        $carla = $this->assertMonth($this->carla, 0, 0);
        $this->assertSame([], $carla['items']);
    }
}
