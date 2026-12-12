<?php

namespace App\Support;

/**
 * Regra da chave Pix: normalizar, reconhecer o tipo e validar.
 *
 * A chave é guardada na forma limpa, sem máscara, e o tipo não é guardado: a própria forma o identifica.
 *
 *  - `cpf`: 11 dígitos; `cnpj`: 14 dígitos (os dois com os dígitos verificadores certos);
 *  - `phone`: celular, `+55` + DDD + 9 dígitos, ex.: `+5571999999999`;
 *  - `email`: minúsculas, sem espaços nas pontas, até 77 caracteres (o que cabe no campo 26 do BR Code sem a descrição);
 *  - `random`: chave aleatória, UUID em minúsculas e com os hífens.
 *
 * Estática e sem estado: não consulta banco (feature 20261211-chave-pix-tipada-e-crc, TASK-752).
 */
class PixKey
{
    public const TYPE_CPF = 'cpf';

    public const TYPE_CNPJ = 'cnpj';

    public const TYPE_PHONE = 'phone';

    public const TYPE_EMAIL = 'email';

    public const TYPE_RANDOM = 'random';

    public const STATUS_NONE = 'none';

    public const STATUS_OK = 'ok';

    public const STATUS_INVALID = 'invalid';

    /** Maior chave de e-mail: o que sobra no campo 26 do BR Code (99) sem a descrição, depois do gui (18) e do cabeçalho da chave (4). */
    public const MAX_EMAIL_LENGTH = 77;

    // Todas as regex terminam com o modificador `D`: sem ele o `$` também casa antes de um `\n` final, e `type()` é
    // público (TASK-765, item 179 do backlog).
    private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD';

    /** Celular: DDD de 11 a 99 (nenhum DDD termina em 0), nono dígito 9 e mais 8 dígitos. */
    private const PHONE_PATTERN = '/^\+55[1-9][1-9]9[0-9]{8}$/D';

    /**
     * Os caracteres que o e-mail de uma chave Pix pode ter, além do que o `filter_var` já confere: o `filter_var`
     * aceita a parte local entre aspas (com `"`, `\` e caractere de controle) e o domínio entre colchetes, e o banco
     * recusa o código gerado com eles. Aqui ficam os símbolos comuns de uma parte local sem aspas e um domínio de
     * letras, dígitos, pontos e hífens (TASK-765, item 179 do backlog).
     */
    private const EMAIL_PATTERN = '/^[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Za-z0-9.-]+$/D';

    /**
     * Aparar as pontas, esvaziar para `null` e, só para e-mail e chave aleatória, baixar a caixa. O resto passa como
     * veio: a máscara é tirada pelo cliente, e o servidor não adivinha o que o texto livre quis dizer.
     */
    public static function normalize(?string $raw): ?string
    {
        $key = trim((string) $raw);

        if ($key === '') {
            return null;
        }

        if (str_contains($key, '@') || preg_match(self::UUID_PATTERN, $key) === 1) {
            return strtolower($key);
        }

        return $key;
    }

    /**
     * Tipo da chave, já normalizada: `cpf`, `cnpj`, `phone`, `email`, `random`, ou `null` quando não é nenhum.
     */
    public static function type(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        if (preg_match('/^\d{11}$/D', $key) === 1) {
            return self::isValidCpf($key) ? self::TYPE_CPF : null;
        }

        if (preg_match('/^\d{14}$/D', $key) === 1) {
            return self::isValidCnpj($key) ? self::TYPE_CNPJ : null;
        }

        if (preg_match(self::PHONE_PATTERN, $key) === 1) {
            return self::TYPE_PHONE;
        }

        if (preg_match(self::UUID_PATTERN, $key) === 1 && $key === strtolower($key)) {
            return self::TYPE_RANDOM;
        }

        if (
            strlen($key) <= self::MAX_EMAIL_LENGTH
            && filter_var($key, FILTER_VALIDATE_EMAIL) !== false
            && preg_match(self::EMAIL_PATTERN, $key) === 1
        ) {
            return self::TYPE_EMAIL;
        }

        return null;
    }

    /** Se a chave, depois de normalizada, é de algum tipo. Chave vazia não é válida. */
    public static function isValid(?string $key): bool
    {
        return self::type(self::normalize($key)) !== null;
    }

    /**
     * `none` sem chave, `ok` quando a chave, normalizada, é de algum tipo, `invalid` nos demais casos. Normaliza antes:
     * um e-mail antigo gravado com maiúsculas está certo, porque o gerador manda a forma minúscula.
     */
    public static function status(?string $key): string
    {
        $normalized = self::normalize($key);

        if ($normalized === null) {
            return self::STATUS_NONE;
        }

        return self::type($normalized) !== null ? self::STATUS_OK : self::STATUS_INVALID;
    }

    private static function isValidCpf(string $digits): bool
    {
        if (self::hasAllEqualDigits($digits)) {
            return false;
        }

        $numbers = array_map('intval', str_split($digits));

        return self::checkDigit(array_slice($numbers, 0, 9), [10, 9, 8, 7, 6, 5, 4, 3, 2]) === $numbers[9]
            && self::checkDigit(array_slice($numbers, 0, 10), [11, 10, 9, 8, 7, 6, 5, 4, 3, 2]) === $numbers[10];
    }

    private static function isValidCnpj(string $digits): bool
    {
        if (self::hasAllEqualDigits($digits)) {
            return false;
        }

        $numbers = array_map('intval', str_split($digits));

        return self::checkDigit(array_slice($numbers, 0, 12), [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) === $numbers[12]
            && self::checkDigit(array_slice($numbers, 0, 13), [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]) === $numbers[13];
    }

    private static function hasAllEqualDigits(string $digits): bool
    {
        return preg_match('/^(\d)\1+$/D', $digits) === 1;
    }

    /**
     * Dígito verificador de CPF e CNPJ: soma ponderada dos dígitos módulo 11; resto 0 ou 1 dá dígito 0, os demais
     * dão 11 menos o resto.
     *
     * @param  array<int, int>  $numbers
     * @param  array<int, int>  $weights
     */
    private static function checkDigit(array $numbers, array $weights): int
    {
        $sum = 0;
        foreach ($numbers as $i => $number) {
            $sum += $number * $weights[$i];
        }

        $remainder = $sum % 11;

        return $remainder < 2 ? 0 : 11 - $remainder;
    }
}
