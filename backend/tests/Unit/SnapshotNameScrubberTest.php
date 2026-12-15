<?php

namespace Tests\Unit;

use App\Support\SnapshotNameScrubber;
use PHPUnit\Framework\TestCase;

/**
 * Troca do nome de uma conta excluída nos JSON de fechamento selado (feature 20261116-exclusao-de-conta,
 * TASK-859, plan §3.1, D3-B). Função pura: recebe o snapshot (`balances`, `expenses`, ...) e devolve o snapshot
 * limpo. Valores, ids, `settlements` e os dados dos outros ficam idênticos.
 */
class SnapshotNameScrubberTest extends TestCase
{
    private const ANA = 10;

    private const BRUNO = 20;

    private const LABEL = 'Conta excluída #10';

    /** Snapshot no formato de hoje (`CycleSummaryService::compute`): ids, `participantDetails` e `userPayerId`. */
    private function newSnapshot(): array
    {
        return [
            'totals' => ['total' => 100.0, 'paid' => 0.0, 'pending' => 100.0],
            'balances' => [
                ['user_id' => self::ANA, 'name' => 'Ana', 'avatarUrl' => 'http://x/ana.png', 'balance' => 50.0],
                ['user_id' => self::BRUNO, 'name' => 'Bruno', 'avatarUrl' => 'http://x/bruno.png', 'balance' => -50.0],
            ],
            'expenses' => [
                [
                    'id' => 1,
                    'description' => 'Mercado da Ana',
                    'value' => 100.0,
                    'payerName' => 'Ana',
                    'payerAvatarUrl' => 'http://x/ana.png',
                    'participants' => ['Ana', 'Bruno'],
                    'participantDetails' => [
                        ['id' => self::ANA, 'name' => 'Ana', 'avatarUrl' => 'http://x/ana.png'],
                        ['id' => self::BRUNO, 'name' => 'Bruno', 'avatarUrl' => 'http://x/bruno.png'],
                    ],
                    'userPayerId' => self::ANA,
                    'userCreatorId' => self::BRUNO,
                ],
                [
                    'id' => 2,
                    'description' => 'Luz',
                    'value' => 40.0,
                    'payerName' => 'Bruno',
                    'payerAvatarUrl' => 'http://x/bruno.png',
                    'participants' => ['Bruno', 'Ana'],
                    'participantDetails' => [
                        ['id' => self::BRUNO, 'name' => 'Bruno', 'avatarUrl' => 'http://x/bruno.png'],
                        ['id' => self::ANA, 'name' => 'Ana', 'avatarUrl' => 'http://x/ana.png'],
                    ],
                    'userPayerId' => self::BRUNO,
                    'userCreatorId' => self::BRUNO,
                ],
            ],
            'settlements' => [['from' => self::BRUNO, 'to' => self::ANA, 'amount' => 50.0]],
        ];
    }

    /** Snapshot selado antes de `userPayerId` e `participantDetails` existirem: só sobra o nome. */
    private function oldSnapshot(): array
    {
        return [
            'balances' => [
                ['user_id' => self::ANA, 'name' => 'Ana', 'balance' => 50.0],
                ['user_id' => self::BRUNO, 'name' => 'Bruno', 'balance' => -50.0],
            ],
            'expenses' => [
                ['id' => 1, 'description' => 'Mercado', 'value' => 100.0, 'payerName' => 'Ana', 'participants' => ['Ana', 'Bruno']],
                ['id' => 2, 'description' => 'Luz', 'value' => 40.0, 'payerName' => 'Bruno', 'participants' => ['Bruno', 'Ana']],
            ],
            'settlements' => [['from' => self::BRUNO, 'to' => self::ANA, 'amount' => 50.0]],
        ];
    }

    private function scrub(array $snapshot): array
    {
        return SnapshotNameScrubber::scrub($snapshot, self::ANA, 'Ana', self::LABEL);
    }

    public function test_a_new_snapshot_gets_the_label_only_where_the_user_is(): void
    {
        $out = $this->scrub($this->newSnapshot());

        $this->assertSame(self::LABEL, $out['balances'][0]['name']);
        $this->assertNull($out['balances'][0]['avatarUrl']);
        $this->assertSame('Bruno', $out['balances'][1]['name']);
        $this->assertSame('http://x/bruno.png', $out['balances'][1]['avatarUrl']);

        $first = $out['expenses'][0];
        $this->assertSame(self::LABEL, $first['payerName']);
        $this->assertNull($first['payerAvatarUrl']);
        $this->assertSame([self::LABEL, 'Bruno'], $first['participants']);
        $this->assertSame(self::LABEL, $first['participantDetails'][0]['name']);
        $this->assertNull($first['participantDetails'][0]['avatarUrl']);
        $this->assertSame('Bruno', $first['participantDetails'][1]['name']);

        $second = $out['expenses'][1];
        $this->assertSame('Bruno', $second['payerName']);
        $this->assertSame('http://x/bruno.png', $second['payerAvatarUrl']);
        $this->assertSame(['Bruno', self::LABEL], $second['participants']);
        $this->assertSame(self::LABEL, $second['participantDetails'][1]['name']);
    }

    public function test_values_ids_and_settlements_are_identical(): void
    {
        $before = $this->newSnapshot();
        $out = $this->scrub($before);

        $this->assertSame($before['totals'], $out['totals']);
        $this->assertSame($before['settlements'], $out['settlements']);
        foreach ($before['expenses'] as $i => $expense) {
            foreach (['id', 'description', 'value', 'userPayerId', 'userCreatorId'] as $key) {
                $this->assertSame($expense[$key], $out['expenses'][$i][$key], $key);
            }
            foreach ($expense['participantDetails'] as $j => $detail) {
                $this->assertSame($detail['id'], $out['expenses'][$i]['participantDetails'][$j]['id']);
            }
        }
        $this->assertSame(self::ANA, $out['balances'][0]['user_id']);
        $this->assertSame(50.0, $out['balances'][0]['balance']);
    }

    public function test_an_old_snapshot_is_replaced_by_text_equality(): void
    {
        $out = $this->scrub($this->oldSnapshot());

        $this->assertSame(self::LABEL, $out['balances'][0]['name']);
        $this->assertSame('Bruno', $out['balances'][1]['name']);
        $this->assertSame(self::LABEL, $out['expenses'][0]['payerName']);
        $this->assertSame([self::LABEL, 'Bruno'], $out['expenses'][0]['participants']);
        $this->assertSame('Bruno', $out['expenses'][1]['payerName']);
        $this->assertSame(['Bruno', self::LABEL], $out['expenses'][1]['participants']);
        $this->assertArrayNotHasKey('avatarUrl', $out['balances'][0], 'campo ausente não é inventado');
        $this->assertArrayNotHasKey('payerAvatarUrl', $out['expenses'][0]);
        $this->assertSame($this->oldSnapshot()['settlements'], $out['settlements']);
    }

    public function test_a_new_snapshot_never_touches_a_namesake_with_another_id(): void
    {
        $snapshot = $this->newSnapshot();
        $snapshot['balances'][1]['name'] = 'Ana';
        $snapshot['expenses'][1]['payerName'] = 'Ana';
        $snapshot['expenses'][1]['participantDetails'][0]['name'] = 'Ana';
        $snapshot['expenses'][1]['participants'][0] = 'Ana';

        $out = $this->scrub($snapshot);

        $this->assertSame('Ana', $out['balances'][1]['name'], 'a outra Ana (id 20) fica como está');
        $this->assertSame('Ana', $out['expenses'][1]['payerName']);
        $this->assertSame('Ana', $out['expenses'][1]['participantDetails'][0]['name']);
        $this->assertSame(['Ana', self::LABEL], $out['expenses'][1]['participants']);
    }

    public function test_applying_twice_gives_the_same_result(): void
    {
        foreach ([$this->newSnapshot(), $this->oldSnapshot()] as $snapshot) {
            $once = $this->scrub($snapshot);

            $this->assertSame($once, $this->scrub($once));
        }
    }

    public function test_missing_fields_do_not_throw(): void
    {
        $this->assertSame([], $this->scrub([]));
        $this->assertSame(['expenses' => [], 'balances' => []], $this->scrub(['expenses' => [], 'balances' => []]));

        $out = $this->scrub(['expenses' => [['id' => 1]], 'balances' => [['balance' => 1.0]]]);

        $this->assertSame(['expenses' => [['id' => 1]], 'balances' => [['balance' => 1.0]]], $out);
    }

    public function test_a_user_who_is_not_in_the_snapshot_changes_nothing(): void
    {
        $snapshot = $this->newSnapshot();

        $this->assertSame($snapshot, SnapshotNameScrubber::scrub($snapshot, 999, 'Zé', 'Conta excluída #999'));
    }
}
