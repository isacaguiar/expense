<?php

namespace Tests\Unit;

use App\Support\SpendingCategory;
use PHPUnit\Framework\TestCase;

/**
 * As categorias de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.1, TASK-708): lista
 * fixa em código; "Categoria não informada" é `null`, não uma chave.
 */
class SpendingCategoryTest extends TestCase
{
    public function test_exposes_the_six_keys_and_labels_in_order(): void
    {
        $this->assertSame(['food', 'housing', 'transport', 'health', 'leisure', 'other'], SpendingCategory::keys());
        $this->assertSame([
            ['key' => 'food', 'label' => 'Alimentação'],
            ['key' => 'housing', 'label' => 'Moradia'],
            ['key' => 'transport', 'label' => 'Transporte'],
            ['key' => 'health', 'label' => 'Saúde'],
            ['key' => 'leisure', 'label' => 'Lazer'],
            ['key' => 'other', 'label' => 'Outros'],
        ], SpendingCategory::all());
    }

    public function test_accepts_only_known_keys(): void
    {
        foreach (SpendingCategory::keys() as $key) {
            $this->assertTrue(SpendingCategory::isValid($key), $key);
        }

        $this->assertFalse(SpendingCategory::isValid('unknown'));
        $this->assertFalse(SpendingCategory::isValid(''));
        $this->assertFalse(SpendingCategory::isValid(null));
        // "Categoria não informada" é o filtro `none` e o `null` gravado, nunca uma categoria atribuível.
        $this->assertFalse(SpendingCategory::isValid(SpendingCategory::NONE));
    }

    public function test_label_falls_back_to_sem_categoria(): void
    {
        $this->assertSame('Moradia', SpendingCategory::label('housing'));
        $this->assertSame('Categoria não informada', SpendingCategory::label(null));
        $this->assertSame('Categoria não informada', SpendingCategory::label('unknown'));
    }
}
