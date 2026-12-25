<?php

// Semeia o banco de teste do ensaio de restauração (rehearsal_restore.sh). Só roda no banco 3307.
if ((int) config('database.connections.mysql.port') !== 3307) {
    exit("abortado: porta diferente de 3307\n");
}
use App\Models\Expense;
use App\Models\Group;
use App\Models\User;

$ana = User::factory()->create(['email' => 'ana.ensaio@restauracao.test']);
$bruno = User::factory()->create(['email' => 'bruno.ensaio@restauracao.test']);
$carla = User::factory()->create(['email' => 'carla.ensaio@restauracao.test']);
$group = Group::create(['name' => 'Grupo do ensaio', 'created_by' => $ana->id]);
$group->members()->attach([$ana->id, $bruno->id]);
$expense = Expense::create([
    'create_date' => now(), 'date_payment' => now()->toDateString(), 'description' => 'Despesa do ensaio',
    'expense_type' => 'IN_CASH', 'installments' => 1, 'total_value' => 100, 'group_id' => $group->id,
    'user_creator_id' => $ana->id, 'user_payer_id' => $ana->id, 'deleted' => false,
]);
$expense->payers()->sync([$ana->id, $bruno->id]);
$expense->quotas()->create(['date_expected' => now()->toDateString(), 'number' => 1, 'paid' => false, 'value_quota' => 50]);
echo 'IDS='.$ana->id.','.$bruno->id.','.$carla->id."\n";
