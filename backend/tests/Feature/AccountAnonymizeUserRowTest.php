<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Group;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-890 (feature 20261116-exclusao-de-conta, plan §3, R1, R7, C1, C2): o `anonymize` conclui a linha de
 * `ex_users` (rótulo único, e-mail `.invalid`, hash inutilizável, dados pessoais nulos, `anonymized_at`) e apaga o
 * arquivo da foto depois do commit.
 */
class AccountAnonymizeUserRowTest extends TestCase
{
    use DatabaseTransactions;

    private User $ana;

    private User $bruno;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->ana = User::factory()->create(['password' => Hash::make('senha-da-ana')]);
        $this->ana->forceFill([
            'pix' => 'ana@pix.example', 'whatsapp' => '5511999990000', 'google_id' => 'g-123',
            'avatar_url' => 'https://example.test/a.png', 'notify_whatsapp' => true,
            'photo_path' => 'avatares/'.$this->ana->id.'/foto.png',
        ])->save();
        Storage::disk('local')->put($this->ana->photo_path, 'bytes');
        $this->bruno = User::factory()->create();
    }

    private function freshRequest(): void
    {
        auth()->forgetGuards();
        app('tymon.jwt')->unsetToken();
        auth()->shouldUse('api');
    }

    private function anonymizeIt(?User $user = null): array
    {
        return app(AccountLifecycleService::class)->anonymize($user ?? $this->ana);
    }

    public function test_the_row_becomes_the_unique_label_without_personal_data(): void
    {
        $oldEmail = $this->ana->email;

        $this->anonymizeIt();

        $row = User::find($this->ana->id);
        $this->assertSame('Conta excluída #'.$row->id, $row->name);
        $this->assertSame('excluida-'.$row->id.'@excluida.invalid', $row->email);
        $this->assertNotSame($oldEmail, $row->email);
        foreach (['pix', 'whatsapp', 'google_id', 'avatar_url', 'photo_path'] as $column) {
            $this->assertNull($row->getRawOriginal($column), $column);
        }
        $this->assertFalse((bool) $row->notify_whatsapp);
        $this->assertNotNull($row->anonymized_at);
        $this->assertTrue($row->isAnonymized());
    }

    public function test_the_password_is_an_unusable_bcrypt_hash_and_attempt_does_not_throw(): void
    {
        $this->anonymizeIt();
        $row = User::find($this->ana->id);

        $this->assertNotNull($row->password);
        $this->assertStringStartsWith('$2y$04$', $row->password);
        $this->assertFalse(Hash::check('senha-da-ana', $row->password));
        $this->assertFalse(Auth::attempt(['email' => $row->email, 'password' => 'qualquer']));
    }

    public function test_two_deleted_accounts_get_distinct_labels_and_emails(): void
    {
        $this->anonymizeIt();
        $this->anonymizeIt($this->bruno);

        $a = User::find($this->ana->id);
        $b = User::find($this->bruno->id);
        $this->assertNotSame($a->name, $b->name);
        $this->assertNotSame($a->email, $b->email);
    }

    public function test_the_real_email_and_google_id_are_free_for_a_new_account(): void
    {
        $email = $this->ana->email;
        $this->anonymizeIt();

        $new = User::create(['name' => 'Nova', 'email' => $email, 'password' => Hash::make('x')]);
        $new->forceFill(['google_id' => 'g-123'])->save();

        $this->assertNotSame($this->ana->id, $new->id);
        $this->assertSame(2, User::whereIn('id', [$this->ana->id, $new->id])->count());
    }

    public function test_the_photo_file_is_deleted_after_the_commit(): void
    {
        $path = $this->ana->photo_path;
        Storage::disk('local')->assertExists($path);

        $this->anonymizeIt();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_a_failure_deleting_the_photo_is_logged_and_does_not_undo_the_deletion(): void
    {
        Log::spy();
        $disk = \Mockery::mock(\Illuminate\Contracts\Filesystem\Filesystem::class);
        $disk->shouldReceive('delete')->andThrow(new \RuntimeException('disco indisponivel'));
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $this->anonymizeIt();

        $this->assertTrue(User::find($this->ana->id)->isAnonymized());
        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context = []) => $context === ['user_id' => $this->ana->id, 'exception' => \RuntimeException::class]
        )->once();
    }

    public function test_the_previous_token_answers_401(): void
    {
        $token = auth('api')->login($this->ana);
        $this->anonymizeIt();
        $this->freshRequest();

        $this->withToken($token)->getJson('/api/me')->assertStatus(401);
    }

    public function test_an_expense_shows_her_only_with_id_and_label(): void
    {
        $group = Group::create(['name' => 'Casa', 'created_by' => $this->bruno->id]);
        $group->members()->attach([$this->ana->id, $this->bruno->id]);
        $expense = Expense::create([
            'create_date' => now(), 'date_payment' => '2026-12-03', 'description' => 'Mercado',
            'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
            'user_creator_id' => $this->bruno->id, 'user_payer_id' => $this->bruno->id, 'deleted' => false,
        ]);
        $expense->payers()->sync([$this->ana->id, $this->bruno->id]);
        $expense->quotas()->create(['date_expected' => '2026-12-10', 'number' => 1, 'paid' => true, 'value_quota' => 50]);

        $this->anonymizeIt();

        $this->freshRequest();
        $token = auth('api')->login($this->bruno);
        $this->freshRequest();
        $response = $this->withToken($token)->getJson("/api/expenses/{$expense->id}")->assertOk();

        $payer = collect($response->json('payers'))->firstWhere('id', $this->ana->id);
        $this->assertSame(['id', 'name'], array_keys($payer));
        $this->assertSame('Conta excluída #'.$this->ana->id, $payer['name']);
    }
}
