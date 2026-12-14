<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\Quota;
use App\Models\User;
use App\Services\CycleSummaryService;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Paridade entre as duas regras de data das ocorrências (feature 20261206-controle-de-gastos-pessoais, plan
 * §2.2, TASK-710): `PersonalSpendingService::liveOccurrences()` repete, numa consulta única, a regra de
 * `CycleSummaryService::entries()`, que é por grupo. Aqui as duas leem o mesmo conjunto de despesas e têm de
 * devolver as mesmas ocorrências (despesa, data e valor) na mesma janela, para o participante.
 *
 * Se alguém mudar uma das duas regras sozinha, este teste quebra. Cobre CA-03 e CA-04: parcelada com
 * retroativa e nascida quitada, À Vista, Fixa com e sem fim, com ocorrência congelada, e janelas que
 * atravessam a virada do mês e vários meses.
 */
class PersonalSpendingParityWithCycleEntriesTest extends TestCase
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

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
        $this->carla = User::factory()->create();

        $this->casa = $this->groupOf('Casa', [$this->ana, $this->bruno, $this->carla]);
        $this->viagem = $this->groupOf('Viagem', [$this->ana, $this->bruno]);

        $this->seed3Types();
    }

    /**
     * @param  array<int, User>  $members
     */
    private function groupOf(string $name, array $members): Group
    {
        $group = Group::create(['name' => $name, 'created_by' => $members[0]->id]);
        $group->members()->attach(array_map(fn (User $user) => $user->id, $members));

        return $group;
    }

    /**
     * @param  array<int, User>  $participants
     */
    private function expense(Group $group, array $participants, float $total, string $date, string $type = 'IN_CASH', int $installments = 1, array $extra = []): Expense
    {
        $expense = Expense::create(array_merge([
            'create_date' => now(),
            'date_payment' => $date,
            'description' => $type.' '.$date,
            'expense_type' => $type,
            'installments' => $installments,
            'total_value' => $total,
            'group_id' => $group->id,
            'user_creator_id' => $participants[0]->id,
            'user_payer_id' => $participants[0]->id,
            'deleted' => false,
        ], $extra));
        $expense->payers()->sync(array_map(fn (User $user) => $user->id, $participants));

        return $expense;
    }

    private function quota(Expense $expense, string $date, float $value, int $number, array $extra = []): Quota
    {
        return $expense->quotas()->create(array_merge([
            'date_expected' => $date,
            'number' => $number,
            'paid' => false,
            'value_quota' => $value,
        ], $extra));
    }

    private function seed3Types(): void
    {
        $all = [$this->ana, $this->bruno, $this->carla];
        $pair = [$this->ana, $this->bruno];

        // À Vista, sem parcela, e À Vista com a parcela dando o valor.
        $this->expense($this->casa, $all, 300, '2026-12-10');
        $withQuota = $this->expense($this->casa, $pair, 200, '2026-11-25');
        $this->quota($withQuota, '2026-11-25', 150, 1);

        // Parcelada retroativa: parcelas de antes do `date_payment`, uma nascida quitada.
        $installments = $this->expense($this->casa, $all, 400, '2026-11-10', 'IN_INSTALLMENTS', 4);
        $this->quota($installments, '2026-09-28', 100, 1, ['born_paid' => true, 'paid' => true]);
        $this->quota($installments, '2026-10-28', 100, 2, ['born_paid' => true, 'paid' => true]);
        $this->quota($installments, '2026-11-28', 100, 3);
        $this->quota($installments, '2026-12-28', 100, 4);

        // Fixa sem fim, com a ocorrência de outubro congelada com outro valor; no dia 31.
        $fixed = $this->expense($this->casa, $all, 90, '2026-08-31', 'FIXED');
        $this->quota($fixed, '2026-10-31', 120, 1);

        // Fixa que termina dentro da janela e Fixa que começa dentro dela.
        $this->expense($this->casa, $pair, 80, '2026-09-15', 'FIXED', 1, ['fixed_recurrence_ends_at' => '2026-12-01']);
        $this->expense($this->casa, $pair, 60, '2026-12-05', 'FIXED');

        // Excluída: fora das duas.
        $this->expense($this->casa, $pair, 999, '2026-12-11', 'IN_CASH', 1, ['deleted' => true]);

        // Outro grupo, e uma despesa da Casa em que a Carla não participa.
        $this->expense($this->viagem, $pair, 500, '2026-12-20');
        $this->expense($this->casa, $pair, 70, '2026-12-15');
    }

    /**
     * @return array<int, array{string, string}> janelas [início, fim]
     */
    private function windows(): array
    {
        return [
            ['2026-09-01', '2026-09-30'],
            ['2026-10-01', '2026-10-31'],
            ['2026-11-01', '2026-11-30'],
            ['2026-12-01', '2026-12-31'],
            // Um ciclo que atravessa a virada do mês, como o de um grupo com fechamento no dia 19.
            ['2026-11-20', '2026-12-19'],
            // Vários meses de uma vez, para a projeção da Fixa mês a mês.
            ['2026-10-15', '2027-02-14'],
        ];
    }

    /**
     * @param  iterable<array{expense_id: int, date: string, value: float}>  $rows
     * @return array<int, string>
     */
    private function keys(iterable $rows): array
    {
        $keys = [];

        foreach ($rows as $row) {
            $keys[] = $row['expense_id'].'|'.$row['date'].'|'.number_format($row['value'], 2, '.', '');
        }

        sort($keys);

        return $keys;
    }

    /**
     * O que `entries()` devolve, grupo a grupo, restrito às despesas em que o usuário participa do rateio.
     *
     * @return array<int, string>
     */
    private function expectedFromEntries(User $user, Carbon $start, Carbon $end): array
    {
        $rows = [];

        foreach ([$this->casa, $this->viagem] as $group) {
            if (! $group->members()->where('ex_users.id', $user->id)->exists()) {
                continue;
            }

            foreach (app(CycleSummaryService::class)->entries($group->id, $start, $end) as $entry) {
                if ($entry['expense']->payers->contains('id', $user->id)) {
                    $rows[] = [
                        'expense_id' => $entry['expense']->id,
                        'date' => $entry['date']->toDateString(),
                        'value' => $entry['value'],
                    ];
                }
            }
        }

        return $this->keys($rows);
    }

    /**
     * @return array<int, string>
     */
    private function actualFromService(User $user, Carbon $start, Carbon $end): array
    {
        return $this->keys(
            app(PersonalSpendingService::class)->liveOccurrences($user, $start, $end)->map(fn (array $item) => [
                'expense_id' => $item['expense_id'],
                'date' => $item['date'],
                'value' => $item['occurrence_value'],
            ])
        );
    }

    public function test_the_service_returns_the_same_occurrences_as_the_cycle_entries_in_every_window(): void
    {
        $nonEmpty = 0;

        foreach ([$this->ana, $this->bruno, $this->carla] as $user) {
            foreach ($this->windows() as [$from, $to]) {
                $start = Carbon::parse($from);
                $end = Carbon::parse($to);

                $expected = $this->expectedFromEntries($user, $start, $end);

                $this->assertSame($expected, $this->actualFromService($user, $start, $end), "usuário {$user->id}, janela {$from} a {$to}");

                $nonEmpty += count($expected) > 0 ? 1 : 0;
            }
        }

        // Garante que a comparação não é vazia: o cenário produz ocorrências na maioria das janelas.
        $this->assertGreaterThan(10, $nonEmpty);
    }

    public function test_the_scenario_exercises_every_kind_of_occurrence(): void
    {
        $service = app(PersonalSpendingService::class);
        $seen = [];

        foreach ($this->windows() as [$from, $to]) {
            foreach ($service->liveOccurrences($this->bruno, Carbon::parse($from), Carbon::parse($to)) as $item) {
                $seen[$item['expense_type']] = true;
            }
        }

        // Sem os três tipos presentes, a paridade acima não provaria nada sobre a regra do tipo que faltasse.
        $this->assertEqualsCanonicalizing(['IN_CASH', 'IN_INSTALLMENTS', 'FIXED'], array_keys($seen));
    }
}
