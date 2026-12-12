<?php

namespace App\Support;

/**
 * Categorias de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.1, D4): uma lista
 * fixa em código, sem tabela, porque a categoria personalizada está fora de escopo. A chave é o que se
 * grava e se valida; o rótulo é o que a tela mostra. "Categoria não informada" não é uma chave: é `null` na
 * gravação e `NONE` no filtro da consulta.
 */
final class SpendingCategory
{
    /** Valor do filtro `category` para os itens sem categoria. */
    public const NONE = 'none';

    public const FOOD = 'food';

    public const HOUSING = 'housing';

    public const TRANSPORT = 'transport';

    public const HEALTH = 'health';

    public const LEISURE = 'leisure';

    public const OTHER = 'other';

    /**
     * @var array<string, string> chave => rótulo, na ordem em que a tela lista
     */
    private const LABELS = [
        self::FOOD => 'Alimentação',
        self::HOUSING => 'Moradia',
        self::TRANSPORT => 'Transporte',
        self::HEALTH => 'Saúde',
        self::LEISURE => 'Lazer',
        self::OTHER => 'Outros',
    ];

    /**
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function all(): array
    {
        $all = [];

        foreach (self::LABELS as $key => $label) {
            $all[] = ['key' => $key, 'label' => $label];
        }

        return $all;
    }

    public static function isValid(?string $key): bool
    {
        return $key !== null && array_key_exists($key, self::LABELS);
    }

    public static function label(?string $key): string
    {
        return self::LABELS[$key] ?? 'Categoria não informada';
    }
}
