<?php

namespace Tests\Feature;

use App\Models\PersonalExpense;
use App\Models\User;
use App\Support\InstallmentSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * `POST/PUT/DELETE /api/me/personal-expenses`: o lançamento privado de "Meus gastos" (feature
 * 20261206-controle-de-gastos-pessoais, plan §3.2, TASK-715). "Agora" é 15/12/2026, congelado.
 */
class PersonalExpenseControllerTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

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
     * @param  array<string, mixed>  $body
     */
    private function send(string $method, string $uri, User $user, array $body = [])
    {
        return $this->withToken(auth('api')->login($user))->json($method, $uri, $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return array_merge(['description' => 'Padaria', 'date' => '2026-12-05', 'amount' => 12.5, 'category' => 'food'], $override);
    }

    private function monthTotal(User $user, string $month)
    {
        return $this->send('GET', '/api/me/spending?month='.$month, $user);
    }

    public function test_it_requires_authentication(): void
    {
        $expense = PersonalExpense::factory()->create(['user_id' => $this->ana->id]);

        $this->postJson('/api/me/personal-expenses', $this->payload())->assertStatus(401);
        $this->putJson('/api/me/personal-expenses/'.$expense->id, $this->payload())->assertStatus(401);
        $this->deleteJson('/api/me/personal-expenses/'.$expense->id)->assertStatus(401);
        $this->assertFalse($expense->fresh()->deleted);
    }

    public function test_store_creates_the_expense_for_the_token_user_and_returns_the_item(): void
    {
        $response = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->assertStatus(201);

        $response->assertJsonPath('kind', 'personal')
            ->assertJsonPath('description', 'Padaria')
            ->assertJsonPath('date', '2026-12-05')
            ->assertJsonPath('category', 'food')
            ->assertJsonPath('category_label', 'Alimentação')
            ->assertJsonPath('origin.type', 'personal')
            ->assertJsonPath('expense_id', null);
        $this->assertEquals(12.5, $response->json('amount'));

        $row = PersonalExpense::find($response->json('personal_id'));
        $this->assertSame($this->bruno->id, $row->user_id);
        $this->assertFalse($row->deleted);
        $this->assertSame('p:'.$row->id, $response->json('key'));
    }

    public function test_store_ignores_a_user_id_sent_in_the_body(): void
    {
        $response = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['user_id' => $this->ana->id, 'deleted' => true]))->assertStatus(201);

        $row = PersonalExpense::find($response->json('personal_id'));
        $this->assertSame($this->bruno->id, $row->user_id);
        $this->assertFalse($row->deleted);
    }

    public function test_category_is_optional(): void
    {
        $response = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['category' => null]))->assertStatus(201);

        $response->assertJsonPath('category', null)->assertJsonPath('category_label', 'Categoria não informada');
    }

    public function test_invalid_bodies_are_rejected_with_422_and_nothing_is_saved(): void
    {
        $cases = [
            'amount' => [0, -5, 'abc', 12.345, '10.999', 100000000],
            'description' => ['', '   ', str_repeat('a', 121)],
            'date' => ['', '2019-12-31', '2027-01-01', '05/12/2026', '2026-02-30', 'x'],
            'category' => ['unknown', 'none', 'FOOD'],
        ];

        foreach ($cases as $field => $values) {
            foreach ($values as $value) {
                $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload([$field => $value]))
                    ->assertStatus(422)
                    ->assertJsonValidationErrors($field);
            }
        }

        $this->assertSame(0, PersonalExpense::where('user_id', $this->bruno->id)->count());
    }

    public function test_store_without_a_type_creates_a_cash_expense(): void
    {
        $response = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->assertStatus(201);

        $row = PersonalExpense::find($response->json('personal_id'));
        $this->assertSame('IN_CASH', $row->expense_type);
        $this->assertSame(1, $row->installments);
        $this->assertNull($row->recurrence_ends_at);
    }

    public function test_store_saves_each_type(): void
    {
        $installments = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'installments' => 3, 'amount' => 300]))->assertStatus(201);
        $fixed = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => 'FIXED', 'installments' => 7]))->assertStatus(201);
        $cash = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => 'IN_CASH', 'installments' => 9]))->assertStatus(201);

        $row = PersonalExpense::find($installments->json('personal_id'));
        $this->assertSame(['IN_INSTALLMENTS', 3], [$row->expense_type, $row->installments]);
        $this->assertSame('300.00', $row->amount);

        // Fora da Parcelada o número de parcelas enviado é ignorado.
        $row = PersonalExpense::find($fixed->json('personal_id'));
        $this->assertSame(['FIXED', 1], [$row->expense_type, $row->installments]);
        $row = PersonalExpense::find($cash->json('personal_id'));
        $this->assertSame(['IN_CASH', 1], [$row->expense_type, $row->installments]);
    }

    public function test_installments_are_validated_only_for_the_installment_type(): void
    {
        $invalid = [null, 0, 1, 121, 'abc', 2.5];

        foreach ($invalid as $value) {
            $body = $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'amount' => 100]);
            if ($value !== null) {
                $body['installments'] = $value;
            }

            $this->send('POST', '/api/me/personal-expenses', $this->bruno, $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors('installments');
        }

        foreach (['unknown', 'cash', 'fixed', 'FIXA'] as $type) {
            $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => $type]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('expense_type');
        }

        $this->assertSame(0, PersonalExpense::where('user_id', $this->bruno->id)->count());

        foreach ([2, 120] as $count) {
            $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'installments' => $count, 'amount' => 100]))->assertStatus(201);
        }
    }

    public function test_the_longest_series_fits_and_the_year_limit_is_the_groups_own(): void
    {
        // A data do cadastro vai só até o fim do mês atual, então o ano 9999 não é alcançável pela API; a
        // conferência é a mesma `fits` do grupo, travada aqui direto.
        $this->assertTrue(InstallmentSchedule::fits('2026-12-05', 120));
        $this->assertFalse(InstallmentSchedule::fits('9999-12-05', 2));

        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'installments' => 120, 'amount' => 1200]))->assertStatus(201);
    }

    public function test_the_date_range_edges_are_accepted(): void
    {
        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['date' => '2020-01-01']))->assertStatus(201);
        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['date' => '2026-12-31']))->assertStatus(201);
        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['amount' => 99999999.99]))->assertStatus(201);
        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['amount' => 0.01]))->assertStatus(201);
    }

    public function test_update_changes_the_expense_and_moving_month_moves_it_between_months(): void
    {
        $id = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload(['date' => '2026-11-10']))->json('personal_id');
        $this->assertEquals(12.5, $this->monthTotal($this->bruno, '2026-11')->json('total'));

        $response = $this->send('PUT', '/api/me/personal-expenses/'.$id, $this->bruno, $this->payload(['date' => '2026-12-02', 'amount' => 20, 'description' => 'Mercado', 'category' => null]))->assertOk();

        $response->assertJsonPath('description', 'Mercado')->assertJsonPath('date', '2026-12-02')->assertJsonPath('category', null);
        $this->assertEquals(20, $response->json('amount'));
        $this->assertSame($id, $response->json('personal_id'));
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-11')->json('total'));
        $this->assertEquals(20, $this->monthTotal($this->bruno, '2026-12')->json('total'));
    }

    public function test_update_validates_like_store_and_keeps_the_row(): void
    {
        $id = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->json('personal_id');

        $this->send('PUT', '/api/me/personal-expenses/'.$id, $this->bruno, $this->payload(['amount' => 0]))->assertStatus(422)->assertJsonValidationErrors('amount');

        $this->assertEquals(12.5, (float) PersonalExpense::find($id)->amount);
    }

    public function test_update_cannot_change_the_type_or_the_number_of_installments(): void
    {
        $cash = PersonalExpense::factory()->create(['user_id' => $this->bruno->id]);
        $parceled = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-12-05', 'amount' => 90]);

        foreach (['IN_INSTALLMENTS', 'FIXED'] as $type) {
            $this->send('PUT', '/api/me/personal-expenses/'.$cash->id, $this->bruno, $this->payload(['expense_type' => $type, 'installments' => 3]))
                ->assertStatus(422)->assertJsonValidationErrors('expense_type');
        }

        $this->send('PUT', '/api/me/personal-expenses/'.$parceled->id, $this->bruno, $this->payload(['expense_type' => 'IN_CASH', 'amount' => 90]))
            ->assertStatus(422)->assertJsonValidationErrors('expense_type');
        $this->send('PUT', '/api/me/personal-expenses/'.$parceled->id, $this->bruno, $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'installments' => 4, 'amount' => 90]))
            ->assertStatus(422)->assertJsonValidationErrors('installments');

        $this->assertSame('IN_CASH', $cash->fresh()->expense_type);
        $this->assertSame(['IN_INSTALLMENTS', 3], [$parceled->fresh()->expense_type, $parceled->fresh()->installments]);

        // O mesmo tipo (ou nenhum, cliente antigo) passa.
        $this->send('PUT', '/api/me/personal-expenses/'.$cash->id, $this->bruno, $this->payload(['expense_type' => 'IN_CASH']))->assertOk();
        $this->send('PUT', '/api/me/personal-expenses/'.$parceled->id, $this->bruno, $this->payload(['installments' => 3, 'amount' => 90]))->assertOk();
    }

    public function test_an_installment_edit_must_resend_the_stored_number_of_installments_even_without_the_type(): void
    {
        $parceled = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-12-05', 'amount' => 90]);

        foreach ([[], ['installments' => 2], ['installments' => 'abc'], ['installments' => 0], ['installments' => '']] as $extra) {
            $this->send('PUT', '/api/me/personal-expenses/'.$parceled->id, $this->bruno, $this->payload(['amount' => 90] + $extra))
                ->assertStatus(422)->assertJsonValidationErrors('installments');
        }

        $this->assertSame(3, $parceled->fresh()->installments);
    }

    public function test_a_started_installment_expense_only_accepts_description_and_category(): void
    {
        // "Agora" é 15/12/2026: a parcela 1 de 10/11 já passou do mês.
        $started = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-11-10', 'amount' => 90.5]);
        $same = ['expense_type' => 'IN_INSTALLMENTS', 'installments' => 3, 'date' => '2026-11-10', 'amount' => 90.50];

        $this->send('PUT', '/api/me/personal-expenses/'.$started->id, $this->bruno, $this->payload(array_merge($same, ['amount' => 100])))
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->send('PUT', '/api/me/personal-expenses/'.$started->id, $this->bruno, $this->payload(['date' => '2026-11-11'] + $same))
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->assertEquals(90.5, (float) $started->fresh()->amount);
        $this->assertSame('2026-11-10', $started->fresh()->date->toDateString());

        // Os valores gravados reenviados (90.5 e 90.50 são o mesmo em centavos) deixam mudar só o texto.
        $this->send('PUT', '/api/me/personal-expenses/'.$started->id, $this->bruno, $this->payload(['description' => 'Notebook', 'category' => 'other'] + $same))
            ->assertOk()->assertJsonPath('description', 'Notebook')->assertJsonPath('category', 'other');
        $this->assertSame('Notebook', $started->fresh()->description);
    }

    public function test_a_not_yet_started_installment_fixed_and_cash_expense_edit_value_and_date(): void
    {
        $first = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-12-05', 'amount' => 90]);
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-06-05', 'amount' => 20]);

        $this->send('PUT', '/api/me/personal-expenses/'.$first->id, $this->bruno, $this->payload(['expense_type' => 'IN_INSTALLMENTS', 'installments' => 3, 'date' => '2026-12-08', 'amount' => 120]))->assertOk();
        $this->send('PUT', '/api/me/personal-expenses/'.$fixed->id, $this->bruno, $this->payload(['date' => '2026-07-01', 'amount' => 25]))->assertOk();

        $this->assertEquals(120, (float) $first->fresh()->amount);
        $this->assertSame('2026-12-08', $first->fresh()->date->toDateString());
        $this->assertEquals(25, (float) $fixed->fresh()->amount);
        $this->assertSame('2026-07-01', $fixed->fresh()->date->toDateString());
    }

    public function test_an_ended_fixed_expense_cannot_start_after_its_end(): void
    {
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-06-05', 'amount' => 20, 'recurrence_ends_at' => '2026-10-01']);

        $this->send('PUT', '/api/me/personal-expenses/'.$fixed->id, $this->bruno, $this->payload(['date' => '2026-10-02']))
            ->assertStatus(422)->assertJsonValidationErrors('date');
        $this->send('PUT', '/api/me/personal-expenses/'.$fixed->id, $this->bruno, $this->payload(['date' => '2026-09-30']))->assertOk();
    }

    public function test_a_foreign_expense_still_answers_404_when_the_edit_would_be_refused(): void
    {
        $foreign = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->ana->id, 'date' => '2026-11-10', 'amount' => 90]);

        $this->send('PUT', '/api/me/personal-expenses/'.$foreign->id, $this->bruno, $this->payload(['expense_type' => 'FIXED']))->assertStatus(404);
    }

    public function test_destroy_marks_it_deleted_and_it_leaves_the_month(): void
    {
        $id = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->json('personal_id');

        $this->send('DELETE', '/api/me/personal-expenses/'.$id, $this->bruno)->assertOk();

        $this->assertTrue(PersonalExpense::find($id)->deleted);
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-12')->json('total'));
        $this->assertSame([], $this->monthTotal($this->bruno, '2026-12')->json('items'));
    }

    public function test_deleting_a_fixed_expense_ends_it_from_the_month_on_and_keeps_the_earlier_months(): void
    {
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-08-10', 'amount' => 20]);

        $this->send('DELETE', '/api/me/personal-expenses/'.$fixed->id.'?month=2026-11', $this->bruno)->assertOk();

        $fresh = $fixed->fresh();
        $this->assertFalse($fresh->deleted);
        $this->assertSame('2026-11-01', $fresh->recurrence_ends_at->toDateString());
        $this->assertEquals(20, $this->monthTotal($this->bruno, '2026-10')->json('total'));
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-11')->json('total'));
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-12')->json('total'));
        $this->assertEquals(20, $this->monthTotal($this->bruno, '2026-08')->json('total'));
    }

    public function test_deleting_a_fixed_expense_in_its_start_month_deletes_it_whole(): void
    {
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-10-31', 'amount' => 20]);

        $this->send('DELETE', '/api/me/personal-expenses/'.$fixed->id.'?month=2026-10', $this->bruno)->assertOk();

        $this->assertTrue($fixed->fresh()->deleted);
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-10')->json('total'));
    }

    public function test_deleting_a_fixed_expense_in_the_current_month_ends_it_this_month(): void
    {
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-08-10', 'amount' => 20]);

        $this->send('DELETE', '/api/me/personal-expenses/'.$fixed->id.'?month=2026-12', $this->bruno)->assertOk();

        $this->assertEquals(20, $this->monthTotal($this->bruno, '2026-11')->json('total'));
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-12')->json('total'));
    }

    public function test_a_fixed_expense_refuses_a_missing_or_out_of_range_month_and_nothing_changes(): void
    {
        $fixed = PersonalExpense::factory()->fixed()->create(['user_id' => $this->bruno->id, 'date' => '2026-08-10', 'recurrence_ends_at' => '2026-11-01']);

        foreach (['', '?month=2026-07', '?month=2027-01', '?month=2026-11', '?month=2026-12'] as $query) {
            $this->send('DELETE', '/api/me/personal-expenses/'.$fixed->id.$query, $this->bruno)
                ->assertStatus(422)
                ->assertJsonValidationErrors('month');
        }

        $fresh = $fixed->fresh();
        $this->assertFalse($fresh->deleted);
        $this->assertSame('2026-11-01', $fresh->recurrence_ends_at->toDateString());

        // Ainda dá para encerrar antes do encerramento já gravado.
        $this->send('DELETE', '/api/me/personal-expenses/'.$fixed->id.'?month=2026-10', $this->bruno)->assertOk();
        $this->assertSame('2026-10-01', $fixed->fresh()->recurrence_ends_at->toDateString());
    }

    public function test_a_malformed_month_is_rejected_for_every_type(): void
    {
        $cash = PersonalExpense::factory()->create(['user_id' => $this->bruno->id]);

        foreach (['2026-13', '2026-1', 'dezembro', '12/2026', '2026-12-01'] as $month) {
            $this->send('DELETE', '/api/me/personal-expenses/'.$cash->id.'?month='.$month, $this->bruno)
                ->assertStatus(422)
                ->assertJsonValidationErrors('month');
        }

        $this->assertFalse($cash->fresh()->deleted);
    }

    public function test_an_installment_expense_is_deleted_only_in_the_month_of_its_first_installment(): void
    {
        $first = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-12-02', 'amount' => 90]);
        $started = PersonalExpense::factory()->installments(3)->create(['user_id' => $this->bruno->id, 'date' => '2026-11-30', 'amount' => 90]);

        $this->send('DELETE', '/api/me/personal-expenses/'.$started->id.'?month=2026-12', $this->bruno)
            ->assertStatus(422)
            ->assertJsonValidationErrors('expense_type');
        $this->assertFalse($started->fresh()->deleted);
        $this->assertEquals(60, $this->monthTotal($this->bruno, '2026-12')->json('total'));

        $this->send('DELETE', '/api/me/personal-expenses/'.$first->id.'?month=2026-12', $this->bruno)->assertOk();
        $this->assertTrue($first->fresh()->deleted);
        $this->assertEquals(30, $this->monthTotal($this->bruno, '2026-12')->json('total'));
    }

    public function test_another_users_expense_answers_404_like_a_missing_one_and_does_not_change(): void
    {
        $foreign = PersonalExpense::factory()->create(['user_id' => $this->ana->id, 'description' => 'Da Ana', 'amount' => 70]);

        $update = $this->send('PUT', '/api/me/personal-expenses/'.$foreign->id, $this->bruno, $this->payload())->assertStatus(404);
        $missingUpdate = $this->send('PUT', '/api/me/personal-expenses/999999', $this->bruno, $this->payload())->assertStatus(404);
        $delete = $this->send('DELETE', '/api/me/personal-expenses/'.$foreign->id, $this->bruno)->assertStatus(404);
        $missingDelete = $this->send('DELETE', '/api/me/personal-expenses/999999', $this->bruno)->assertStatus(404);

        $this->assertSame($missingUpdate->json('message'), $update->json('message'));
        $this->assertSame($missingDelete->json('message'), $delete->json('message'));

        $fresh = $foreign->fresh();
        $this->assertSame('Da Ana', $fresh->description);
        $this->assertEquals(70, (float) $fresh->amount);
        $this->assertFalse($fresh->deleted);
    }

    public function test_an_already_deleted_expense_answers_404_and_cannot_be_edited(): void
    {
        $gone = PersonalExpense::factory()->create(['user_id' => $this->bruno->id, 'deleted' => true]);

        $this->send('PUT', '/api/me/personal-expenses/'.$gone->id, $this->bruno, $this->payload())->assertStatus(404);
        $this->send('DELETE', '/api/me/personal-expenses/'.$gone->id, $this->bruno)->assertStatus(404);
    }

    public function test_a_non_numeric_id_does_not_reach_the_controller(): void
    {
        $this->send('PUT', '/api/me/personal-expenses/abc', $this->bruno, $this->payload())->assertStatus(404);
        $this->send('DELETE', '/api/me/personal-expenses/abc', $this->bruno)->assertStatus(404);
    }

    public function test_an_id_beyond_the_integer_range_is_a_404_not_a_server_error(): void
    {
        $this->send('PUT', '/api/me/personal-expenses/99999999999999999999', $this->bruno, $this->payload())->assertStatus(404);
        $this->send('DELETE', '/api/me/personal-expenses/99999999999999999999', $this->bruno)->assertStatus(404);
    }

    public function test_the_routes_share_the_per_user_spending_limit(): void
    {
        foreach (['POST', 'PUT', 'DELETE'] as $method) {
            $route = collect(Route::getRoutes()->getRoutes())
                ->first(fn ($route) => str_starts_with($route->uri(), 'api/me/personal-expenses') && in_array($method, $route->methods(), true));

            $this->assertContains('throttle:spending', $route->gatherMiddleware(), $method);
            $this->assertContains('jwt.auth', $route->gatherMiddleware(), $method);
        }

        foreach (range(1, 30) as $call) {
            $this->monthTotal($this->bruno, '2026-12')->assertOk();
        }

        $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->assertStatus(429);
        $this->send('POST', '/api/me/personal-expenses', $this->ana, $this->payload())->assertStatus(201);
    }
}
