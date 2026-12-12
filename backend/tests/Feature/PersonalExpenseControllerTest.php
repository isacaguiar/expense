<?php

namespace Tests\Feature;

use App\Models\PersonalExpense;
use App\Models\User;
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

    public function test_destroy_marks_it_deleted_and_it_leaves_the_month(): void
    {
        $id = $this->send('POST', '/api/me/personal-expenses', $this->bruno, $this->payload())->json('personal_id');

        $this->send('DELETE', '/api/me/personal-expenses/'.$id, $this->bruno)->assertOk();

        $this->assertTrue(PersonalExpense::find($id)->deleted);
        $this->assertEquals(0, $this->monthTotal($this->bruno, '2026-12')->json('total'));
        $this->assertSame([], $this->monthTotal($this->bruno, '2026-12')->json('items'));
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
