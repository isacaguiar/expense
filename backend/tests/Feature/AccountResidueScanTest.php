<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\ExpenseClassification;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\GroupInvitation;
use App\Models\Notification;
use App\Models\PersonalExpense;
use App\Models\QuotaPrepayment;
use App\Models\User;
use App\Models\UserPreCreate;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TASK-879 (feature 20261116-exclusao-de-conta, R16, CA-34): a varredura de resíduos. Semeia uma conta com e-mail,
 * nome, Pix, WhatsApp, `google_id` e a descrição de um lançamento privado distintivos em todo lugar em que eles
 * aparecem, exclui e procura essas strings em **toda coluna de texto ou JSON de toda tabela**. Só sobra o que a
 * lista de exceções abaixo declara. Uma tabela ou JSON novo que copie dado pessoal e não entre na limpeza faz
 * este teste falhar (a convenção está em `docs/sdd/06-context-backend.md`).
 */
class AccountResidueScanTest extends TestCase
{
    use DatabaseTransactions;

    private const NAME = 'Zyxwvu Quuxington Resido';

    private const EMAIL = 'zyxwvu.quuxington@residuo.example';

    private const PIX = 'pix-zyxwvu-quux-0001';

    private const WHATSAPP = '5511966554433';

    private const GOOGLE = 'google-sub-zyxwvu-777';

    private const PRIVATE_DESCRIPTION = 'gasto-privado-zyxwvu-secreto';

    private const NOTE = 'obs-do-adiantamento-zyxwvu';

    /**
     * Exceções declaradas (tabela.coluna => motivo): a observação do adiantamento é texto livre da pessoa e o
     * adiantamento fica como as parcelas (R17, CA-40, D4).
     */
    private const ALLOWED = ['ex_quota_prepayments.note' => 'R17: observação do adiantamento'];

    private User $ana;

    private User $bruno;

    /** @return list<string> */
    private function needles(): array
    {
        return [self::NAME, self::EMAIL, self::PIX, self::WHATSAPP, self::GOOGLE, self::PRIVATE_DESCRIPTION, self::NOTE];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->ana = User::factory()->create(['name' => self::NAME, 'email' => self::EMAIL]);
        $this->ana->forceFill(['pix' => self::PIX, 'whatsapp' => self::WHATSAPP, 'google_id' => self::GOOGLE])->save();
        $this->bruno = User::factory()->create();

        $group = Group::create(['name' => 'Casa', 'created_by' => $this->ana->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);

        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-10-03', 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 90, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-10-10', 'number' => 1, 'paid' => true, 'value_quota' => 45]);

        // Notificações dos outros e dela, com o nome.
        Notification::create(['user_id' => $this->bruno->id, 'type' => 'x', 'group_id' => $group->id, 'data' => ['actorName' => self::NAME, 'debtorName' => self::NAME, 'paidByName' => self::NAME]]);
        Notification::create(['user_id' => $this->ana->id, 'type' => 'x', 'group_id' => $group->id, 'data' => ['actorName' => 'Bruno']]);

        // Fechamento selado com o nome dela.
        GroupCycleSnapshot::create([
            'group_id' => $group->id, 'cycle_start' => '2026-10-01', 'cycle_end' => '2026-10-31',
            'totals' => ['paid' => 90],
            'balances' => [['user_id' => $this->ana->id, 'name' => self::NAME, 'avatarUrl' => 'http://x/'.self::PIX.'.png', 'balance' => 0]],
            'expenses' => [[
                'id' => $expense->id, 'payerName' => 'Bruno', 'userPayerId' => $this->bruno->id,
                'participants' => [self::NAME, 'Bruno'],
                'participantDetails' => [['id' => $this->ana->id, 'name' => self::NAME, 'avatarUrl' => null]],
            ]],
            'settlements' => [], 'settled_at' => now(),
        ]);

        // Convite pendente a ela, pré-cadastro e token de recuperação de senha com o e-mail.
        $other = Group::create(['name' => 'Outro', 'created_by' => $this->bruno->id]);
        $other->members()->attach([$this->bruno->id]);
        GroupInvitation::create(['group_id' => $other->id, 'user_id' => $this->ana->id, 'invited_by' => $this->bruno->id, 'status' => GroupInvitation::STATUS_PENDING, 'expires_at' => now()->addDay()]);
        UserPreCreate::create(['name' => self::NAME, 'email' => self::EMAIL, 'whatsapp' => self::WHATSAPP, 'password' => 'x', 'code_hash' => 'c', 'handle_hash' => 'h', 'expires_at' => now()->addDay()]);
        DB::table('ex_password_reset_tokens')->insert(['email' => self::EMAIL, 'token' => 'tok', 'created_at' => now()]);

        // "Meus gastos".
        PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'description' => self::PRIVATE_DESCRIPTION]);
        ExpenseClassification::create(['user_id' => $this->ana->id, 'expense_id' => $expense->id, 'category' => 'food']);

        // Adiantamento dela como devedora, com a observação (exceção R17).
        QuotaPrepayment::factory()->create(['user_id' => $this->ana->id, 'note' => self::NOTE]);
    }

    /** @return list<string> "tabela.coluna" onde a string aparece */
    private function scan(string $needle): array
    {
        $columns = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json','enum')"
        );

        $found = [];
        foreach ($columns as $column) {
            $hit = DB::table($column->t)->whereRaw("CAST(`{$column->c}` AS CHAR) LIKE ?", ['%'.addcslashes($needle, '%_\\').'%'])->exists();
            if ($hit) {
                $found[] = $column->t.'.'.$column->c;
            }
        }

        return $found;
    }

    public function test_the_seed_really_puts_every_needle_in_the_database(): void
    {
        foreach ($this->needles() as $needle) {
            $this->assertNotEmpty($this->scan($needle), "a semente não colocou '{$needle}' em lugar nenhum");
        }
    }

    public function test_after_the_deletion_no_personal_string_is_left_except_the_declared_ones(): void
    {
        $report = app(AccountLifecycleService::class)->anonymize($this->ana);
        $this->assertSame([], $report['blocking']);

        foreach ($this->needles() as $needle) {
            $left = array_values(array_diff($this->scan($needle), array_keys(self::ALLOWED)));
            $this->assertSame([], $left, "resíduo de '{$needle}' em: ".implode(', ', $left));
        }
    }

    public function test_the_only_declared_exception_is_still_there(): void
    {
        app(AccountLifecycleService::class)->anonymize($this->ana);

        $this->assertSame(['ex_quota_prepayments.note'], $this->scan(self::NOTE));
    }
}
