<?php

namespace Tests\Unit\WhatsApp;

use App\Models\Expense;
use App\Models\Quota;
use App\Models\SettlementConfirmation;
use App\Models\User;
use App\Support\WhatsApp\WhatsAppNotifier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-880 (feature 20261116-exclusao-de-conta): conta desativada ou anonimizada não recebe WhatsApp.
 */
class WhatsAppNotifierAccountStateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.x']]], 200)]);

        config()->set('services.whatsapp', [
            'enabled' => true,
            'token' => 'tok',
            'phone_number_id' => '999',
            'api_version' => 'v21.0',
            'locale' => 'pt_BR',
            'templates' => ['expense_proof' => 'tpl_e', 'settlement_proof' => 'tpl_s'],
        ]);
    }

    private function user(int $id, string $name, array $extra = []): User
    {
        return (new User)->forceFill(array_merge([
            'id' => $id,
            'name' => $name,
            'whatsapp' => '(11) 90000-000'.$id,
            'notify_whatsapp' => true,
        ], $extra));
    }

    private function expenseWith(User $credor, array $payers): Expense
    {
        $expense = (new Expense)->forceFill([
            'id' => 50, 'group_id' => 9, 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'user_payer_id' => $credor->id,
        ]);
        $expense->setRelation('payer', $credor);
        $expense->setRelation('payers', collect(array_merge([$credor], $payers)));

        return $expense;
    }

    private function quota(Expense $expense): Quota
    {
        $quota = (new Quota)->forceFill([
            'id' => 77, 'expense_id' => $expense->id, 'value_quota' => 10.0, 'date_expected' => '2026-09-10',
        ]);
        $quota->setRelation('expense', $expense);

        return $quota;
    }

    public function test_expense_proof_skips_deactivated_and_anonymized_recipients_but_sends_to_active(): void
    {
        $credor = $this->user(1, 'Ana');
        $active = $this->user(2, 'Bia');
        $deactivated = $this->user(3, 'Caio', ['deactivated_at' => now()]);
        $anonymized = $this->user(4, 'Duda', ['anonymized_at' => now()]);

        WhatsAppNotifier::expenseProofPaid(
            $this->quota($this->expenseWith($credor, [$active, $deactivated, $anonymized]))
        );

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['to'] === '5511900000002');
    }

    public function test_expense_proof_sends_nothing_when_the_only_recipient_is_deactivated(): void
    {
        $credor = $this->user(1, 'Ana');
        $deactivated = $this->user(3, 'Caio', ['deactivated_at' => now()]);

        WhatsAppNotifier::expenseProofPaid($this->quota($this->expenseWith($credor, [$deactivated])));

        Http::assertNothingSent();
    }

    public function test_settlement_proof_does_not_notify_a_deactivated_creditor(): void
    {
        $creditor = $this->user(1, 'Ana', ['deactivated_at' => now()]);
        $debtor = $this->user(2, 'Bia');
        $confirmation = (new SettlementConfirmation)->forceFill([
            'group_id' => 9, 'amount' => 10, 'cycle_start' => '2026-09-01',
        ]);
        $confirmation->setRelation('toUser', $creditor);
        $confirmation->setRelation('fromUser', $debtor);

        WhatsAppNotifier::settlementProofConfirmed($confirmation);

        Http::assertNothingSent();
    }

    public function test_settlement_proof_still_notifies_an_active_creditor(): void
    {
        $creditor = $this->user(1, 'Ana');
        $debtor = $this->user(2, 'Bia');
        $confirmation = (new SettlementConfirmation)->forceFill([
            'group_id' => 9, 'amount' => 10, 'cycle_start' => '2026-09-01',
        ]);
        $confirmation->setRelation('toUser', $creditor);
        $confirmation->setRelation('fromUser', $debtor);

        WhatsAppNotifier::settlementProofConfirmed($confirmation);

        Http::assertSentCount(1);
    }
}
