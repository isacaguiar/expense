<?php

namespace Tests\Unit;

use App\Support\ClosingBreakdown;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/**
 * TASK-693 (feature 20261129-adiantamento-de-parcela, plan §3): o adiantamento aceito (`prepaid`) sai da
 * fatia do devedor no Relatório de Fechamento. Classe pura, sem framework nem banco.
 */
class ClosingBreakdownPrepaymentTest extends TestCase
{
    private const ANA = 1;

    private const BRUNO = 2;

    private const CARLA = 3;

    /** @return Collection<int, array{id: int, name: string, avatarUrl: ?string}> */
    private function members(): Collection
    {
        return collect([
            ['id' => self::ANA, 'name' => 'Ana', 'avatarUrl' => null],
            ['id' => self::BRUNO, 'name' => 'Bruno', 'avatarUrl' => null],
            ['id' => self::CARLA, 'name' => 'Carla', 'avatarUrl' => null],
        ]);
    }

    /**
     * Despesa de Ana dividida entre `$participants` (ids), com `$prepaid` opcional.
     *
     * @param  array<int, int>  $participants
     * @param  array<int, array{userId: int, amount: float}>|null  $prepaid
     * @return array<string, mixed>
     */
    private function expense(array $participants, float $value, ?array $prepaid = null): array
    {
        $people = array_map(fn (int $id) => $this->members()->firstWhere('id', $id), $participants);

        $expense = [
            'value' => $value,
            'bornPaid' => false,
            'payerName' => 'Ana',
            'userPayerId' => self::ANA,
            'participants' => array_column($people, 'name'),
            'participantDetails' => $people,
        ];

        if ($prepaid !== null) {
            $expense['prepaid'] = $prepaid;
        }

        return $expense;
    }

    /** @return array<int, float> valor por id de devedor da Ana */
    private function debtorsOfAna(array $expenses): array
    {
        $result = ClosingBreakdown::build($expenses, $this->members());
        $row = collect($result['creditors'])->firstWhere('creditor.id', self::ANA);

        return collect($row['debtors'] ?? [])->mapWithKeys(fn ($d) => [$d['id'] => $d['amount']])->all();
    }

    public function test_the_prepaid_amount_comes_off_the_debtors_slice(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO], 100, [['userId' => self::BRUNO, 'amount' => 20.0]]);

        $this->assertSame([self::BRUNO => 30.0], $this->debtorsOfAna([$expense]));
    }

    public function test_the_discount_only_reaches_the_participant_who_prepaid(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO, self::CARLA], 90, [['userId' => self::BRUNO, 'amount' => 30.0]]);

        $this->assertSame([self::CARLA => 30.0], $this->debtorsOfAna([$expense]), 'Bruno quitou e some; Carla segue devendo a fatia cheia');
    }

    public function test_a_debtor_who_settled_everything_by_prepaying_is_not_listed_with_zero(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO], 100, [['userId' => self::BRUNO, 'amount' => 50.0]]);

        $this->assertSame([], $this->debtorsOfAna([$expense]));
    }

    public function test_a_debtor_keeps_the_amount_of_the_other_expenses_when_one_was_prepaid(): void
    {
        $prepaid = $this->expense([self::ANA, self::BRUNO], 100, [['userId' => self::BRUNO, 'amount' => 50.0]]);
        $other = $this->expense([self::ANA, self::BRUNO], 40);

        $this->assertSame([self::BRUNO => 20.0], $this->debtorsOfAna([$prepaid, $other]));
    }

    public function test_the_rounding_residue_of_the_prepaid_slice_does_not_create_a_debt(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO, self::CARLA], 100, [['userId' => self::BRUNO, 'amount' => 33.33]]);

        $this->assertSame([self::CARLA => 33.33], $this->debtorsOfAna([$expense]));
    }

    public function test_the_creditor_advanced_total_does_not_change(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO], 100, [['userId' => self::BRUNO, 'amount' => 50.0]]);

        $result = ClosingBreakdown::build([$expense], $this->members());

        $this->assertSame(100.0, $result['creditors'][0]['advanced_total']);
    }

    public function test_an_expense_without_prepaid_and_an_old_snapshot_come_out_identical(): void
    {
        $plain = $this->expense([self::ANA, self::BRUNO, self::CARLA], 90);
        $emptyPrepaid = $plain + ['prepaid' => []];

        $this->assertSame(
            ClosingBreakdown::build([$plain], $this->members()),
            ClosingBreakdown::build([$emptyPrepaid], $this->members())
        );
        $this->assertSame([self::BRUNO => 30.0, self::CARLA => 30.0], $this->debtorsOfAna([$plain]));
    }

    public function test_a_prepaid_entry_of_someone_else_does_not_discount_the_debtor(): void
    {
        $expense = $this->expense([self::ANA, self::BRUNO], 100, [['userId' => self::CARLA, 'amount' => 50.0]]);

        $this->assertSame([self::BRUNO => 50.0], $this->debtorsOfAna([$expense]));
    }
}
