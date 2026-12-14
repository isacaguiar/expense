<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\PersonalExpense;
use App\Models\User;
use App\Services\CycleSummaryService;
use App\Services\PersonalSpendingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Orçamento de desempenho de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan D2 e §2.1,
 * TASK-719): a consulta de um mês executa um número de queries **fixo**, que não cresce com o número de
 * grupos nem de ciclos selados, e fica dentro de um tempo e de uma memória acordados com 50 grupos e 12
 * meses de histórico selado.
 *
 * Orçamento acordado (registrado em implementation.md): queries = QUERY_BUDGET; tempo da consulta de um mês
 * <= TIME_BUDGET_SECONDS; memória adicional <= MEMORY_BUDGET_BYTES.
 */
class PersonalSpendingQueryBudgetTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Queries de `PersonalSpendingService::view()` para o mês: valor fixo, medido na TASK-719 (8) e subido para 9
     * na TASK-771 da feature 20261211-categoria-sugerida-da-despesa, que lê `suggested_category` das despesas do
     * mês em **uma** consulta (não uma por despesa). Continua igual com 1 ou com 50 grupos.
     */
    private const QUERY_BUDGET = 9;

    private const TIME_BUDGET_SECONDS = 2.0;

    private const MEMORY_BUDGET_BYTES = 64 * 1024 * 1024;

    private User $bruno;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-15');

        $this->ana = User::factory()->create();
        $this->bruno = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Cria `$count` grupos em que o Bruno participa, cada um com uma despesa à vista por mês de dez/2025 a
     * dez/2026 (13 meses) e os 12 ciclos de dez/2025 a nov/2026 selados; dez/2026 fica aberto.
     */
    private function buildGroups(int $count, int $sealedMonths = 12): void
    {
        $cycles = app(CycleSummaryService::class);

        foreach (range(1, $count) as $n) {
            $group = Group::create(['name' => 'Grupo '.$n, 'created_by' => $this->ana->id]);
            $group->members()->attach([$this->ana->id, $this->bruno->id]);

            foreach (range(0, 12) as $offset) {
                $month = Carbon::parse('2025-12-01')->addMonthsNoOverflow($offset);
                $expense = Expense::create([
                    'create_date' => now(),
                    'date_payment' => $month->copy()->day(10)->toDateString(),
                    'description' => 'Despesa '.$n.' '.$month->format('Y-m'),
                    'expense_type' => 'IN_CASH',
                    'installments' => 1,
                    'total_value' => 100 + $offset,
                    'group_id' => $group->id,
                    'user_creator_id' => $this->ana->id,
                    'user_payer_id' => $this->ana->id,
                    'deleted' => false,
                ]);
                $expense->payers()->sync([$this->ana->id, $this->bruno->id]);

                if ($offset < $sealedMonths) {
                    $start = $month->copy()->startOfMonth();
                    $end = $month->copy()->endOfMonth()->startOfDay();
                    $summary = $cycles->compute($group, $start, $end);
                    GroupCycleSnapshot::create([
                        'group_id' => $group->id,
                        'cycle_start' => $start->toDateString(),
                        'cycle_end' => $end->toDateString(),
                        'totals' => $summary['totals'],
                        'expenses' => $summary['expenses'],
                        'balances' => $summary['balances'],
                        'settlements' => $summary['settlements'],
                        'settled_at' => now(),
                    ]);
                }
            }

            if ($n === 1) {
                ExpenseClassification::create(['user_id' => $this->bruno->id, 'expense_id' => $expense->id, 'category' => 'food']);
            }
        }

        PersonalExpense::factory()->count(5)->create(['user_id' => $this->bruno->id, 'date' => '2026-11-05']);
        PersonalExpense::factory()->count(5)->create(['user_id' => $this->bruno->id, 'date' => '2026-12-05']);
    }

    /**
     * @return array{queries: int, seconds: float, bytes: int, view: array<string, mixed>}
     */
    private function measure(string $month): array
    {
        $start = Carbon::parse($month.'-01');
        $service = app(PersonalSpendingService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $memory = memory_get_usage();
        $time = microtime(true);

        $view = $service->view($this->bruno, $start, $start->copy()->endOfMonth()->startOfDay());

        $seconds = microtime(true) - $time;
        $bytes = max(memory_get_peak_usage() - $memory, 0);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return ['queries' => $queries, 'seconds' => $seconds, 'bytes' => $bytes, 'view' => $view];
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_groups_or_sealed_cycles(): void
    {
        $this->buildGroups(1);
        $one = ['open' => $this->measure('2026-12'), 'sealed' => $this->measure('2026-11')];

        $this->buildGroups(49);
        $fifty = ['open' => $this->measure('2026-12'), 'sealed' => $this->measure('2026-11')];

        foreach (['open', 'sealed'] as $kind) {
            $this->assertSame($one[$kind]['queries'], $fifty[$kind]['queries'], "mês {$kind}: o número de queries cresceu com os grupos");
            $this->assertSame(self::QUERY_BUDGET, $fifty[$kind]['queries'], "mês {$kind}: fora do orçamento fixado");
        }

        // A consulta enxerga os 50 grupos: 50 cotas do mês + 10 lançamentos privados (5 por chamada de `buildGroups`).
        $this->assertSame(60, $fifty['sealed']['view']['total_items']);
        $this->assertSame(60, $fifty['open']['view']['total_items']);
    }

    public function test_one_month_with_fifty_groups_and_twelve_sealed_months_fits_the_time_and_memory_budget(): void
    {
        $this->buildGroups(50);

        foreach (['2026-12', '2026-11', '2026-01'] as $month) {
            $measure = $this->measure($month);

            fwrite(STDERR, sprintf("\n[TASK-719] %s: %d queries, %.3f s, %.1f MiB\n", $month, $measure['queries'], $measure['seconds'], $measure['bytes'] / 1048576));

            $this->assertLessThanOrEqual(self::TIME_BUDGET_SECONDS, $measure['seconds'], "mês {$month}: tempo acima do orçamento");
            $this->assertLessThanOrEqual(self::MEMORY_BUDGET_BYTES, $measure['bytes'], "mês {$month}: memória acima do orçamento");
        }
    }
}
