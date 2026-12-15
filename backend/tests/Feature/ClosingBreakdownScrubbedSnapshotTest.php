<?php

namespace Tests\Feature;

use App\Support\ClosingBreakdown;
use App\Support\SnapshotNameScrubber;
use Tests\TestCase;

/**
 * A sonda da D3 (feature 20261116-exclusao-de-conta, TASK-860, plan §3.1): trocar o nome de uma conta excluída nos
 * fechamentos selados não pode quebrar o Relatório de Fechamento (`ClosingBreakdown::build`, item 103). Semeia um
 * snapshot **novo** e um **antigo** com duas contas que serão excluídas (Ana e Carla), aplica o scrubber e compara
 * o relatório de antes (com as duas ainda no grupo) com o de depois (só o Bruno é membro). O resultado fixa
 * `config('account.scrub_snapshots')`.
 */
class ClosingBreakdownScrubbedSnapshotTest extends TestCase
{
    private const ANA = 10;

    private const BRUNO = 20;

    private const CARLA = 30;

    private const LABELS = [self::ANA => 'Conta excluída #10', self::CARLA => 'Conta excluída #30'];

    private const NAMES = [self::ANA => 'Ana', self::BRUNO => 'Bruno', self::CARLA => 'Carla'];

    private function person(int $id): array
    {
        return ['id' => $id, 'name' => self::NAMES[$id], 'avatarUrl' => 'http://x/'.$id.'.png'];
    }

    private function newExpense(int $payer, array $participants, float $value, array $extra = []): array
    {
        return array_merge([
            'id' => random_int(1, 9999),
            'description' => 'Despesa',
            'value' => $value,
            'valuePerPerson' => 999.99,
            'paid' => false,
            'bornPaid' => false,
            'payerName' => self::NAMES[$payer],
            'payerAvatarUrl' => 'http://x/'.$payer.'.png',
            'participants' => array_map(fn (int $id) => self::NAMES[$id], $participants),
            'participantDetails' => array_map(fn (int $id) => ['id' => $id, 'name' => self::NAMES[$id], 'avatarUrl' => 'http://x/'.$id.'.png'], $participants),
            'userPayerId' => $payer,
            'userCreatorId' => $payer,
        ], $extra);
    }

    /** @return array<string, mixed> */
    private function newSnapshot(): array
    {
        return [
            'balances' => collect(self::NAMES)->map(fn (string $name, int $id) => ['user_id' => $id, 'name' => $name, 'avatarUrl' => 'http://x/'.$id.'.png', 'balance' => 0.0])->values()->all(),
            'expenses' => [
                $this->newExpense(self::ANA, [self::ANA, self::BRUNO, self::CARLA], 300.00),
                $this->newExpense(self::CARLA, [self::CARLA, self::BRUNO], 60.00),
                $this->newExpense(self::BRUNO, [self::BRUNO, self::ANA], 40.00, ['prepaid' => [['userId' => self::ANA, 'amount' => 5.0]]]),
                $this->newExpense(self::ANA, [self::BRUNO, self::CARLA], 50.00, ['bornPaid' => true]),
            ],
            'settlements' => [],
        ];
    }

    /** O mesmo ciclo como era selado antes de `userPayerId`, `participantDetails`, `bornPaid` e dos avatares existirem. */
    private function oldSnapshot(): array
    {
        $snapshot = $this->newSnapshot();
        $snapshot['balances'] = array_map(fn (array $b) => ['user_id' => $b['user_id'], 'name' => $b['name'], 'balance' => $b['balance']], $snapshot['balances']);
        $snapshot['expenses'] = array_map(function (array $e) {
            unset($e['userPayerId'], $e['userCreatorId'], $e['participantDetails'], $e['bornPaid'], $e['payerAvatarUrl'], $e['prepaid']);

            return $e;
        }, array_slice($snapshot['expenses'], 0, 3));

        return $snapshot;
    }

    private function scrubBoth(array $snapshot): array
    {
        foreach ([self::ANA, self::CARLA] as $id) {
            $snapshot = SnapshotNameScrubber::scrub($snapshot, $id, self::NAMES[$id], self::LABELS[$id]);
        }

        return $snapshot;
    }

    /** O relatório de antes (as duas contas ainda são membros) e o de depois (só o Bruno é). */
    private function reports(array $snapshot): array
    {
        $before = ClosingBreakdown::build($snapshot['expenses'], collect(array_map(fn (int $id) => $this->person($id), array_keys(self::NAMES))));
        $after = ClosingBreakdown::build($this->scrubBoth($snapshot)['expenses'], collect([$this->person(self::BRUNO)]));

        return [$before['creditors'], $after['creditors']];
    }

    /** Totais por credor e por devedor, pelo nome, com o nome de antes já trocado pelo rótulo. */
    private function totals(array $creditors, bool $mapNames): array
    {
        $name = fn (string $n) => $mapNames ? (self::LABELS[array_search($n, self::NAMES, true)] ?? $n) : $n;
        $out = [];
        foreach ($creditors as $row) {
            $debtors = [];
            foreach ($row['debtors'] as $debtor) {
                $debtors[$name($debtor['name'])] = $debtor['amount'];
            }
            ksort($debtors);
            $out[$name($row['creditor']['name'])] = ['advanced' => $row['advanced_total'], 'debtors' => $debtors];
        }
        ksort($out);

        return $out;
    }

    public function test_the_report_of_a_new_snapshot_keeps_every_total_after_the_scrub(): void
    {
        [$before, $after] = $this->reports($this->newSnapshot());

        $this->assertSame($this->totals($before, true), $this->totals($after, false));
        $this->assertCount(count($before), $after);
        $this->assertSame(array_column(array_column($before, 'creditor'), 'id'), array_column(array_column($after, 'creditor'), 'id'), 'os ids ficam');
    }

    public function test_the_report_of_an_old_snapshot_keeps_every_total_after_the_scrub(): void
    {
        [$before, $after] = $this->reports($this->oldSnapshot());

        $this->assertSame($this->totals($before, true), $this->totals($after, false));
        $this->assertCount(count($before), $after);
    }

    public function test_the_two_excluded_accounts_never_merge_in_either_format(): void
    {
        foreach ([$this->newSnapshot(), $this->oldSnapshot()] as $snapshot) {
            [, $after] = $this->reports($snapshot);

            $names = [];
            foreach ($after as $row) {
                $names[] = $row['creditor']['name'];
                foreach ($row['debtors'] as $debtor) {
                    $names[] = $debtor['name'];
                }
            }

            $this->assertContains(self::LABELS[self::ANA], $names);
            $this->assertContains(self::LABELS[self::CARLA], $names);
            $this->assertNotContains('Ana', $names);
            $this->assertNotContains('Carla', $names);
            $creditorNames = array_column(array_column($after, 'creditor'), 'name');
            $this->assertSame($creditorNames, array_values(array_unique($creditorNames)), 'um credor por conta excluída');
        }
    }

    public function test_the_probe_passed_so_the_scrub_stays_on(): void
    {
        $this->assertTrue(config('account.scrub_snapshots'));
    }
}
