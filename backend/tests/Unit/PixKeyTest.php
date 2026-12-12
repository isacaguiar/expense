<?php

namespace Tests\Unit;

use App\Support\PixKey;
use PHPUnit\Framework\TestCase;

/**
 * Regra da chave Pix (feature 20261211-chave-pix-tipada-e-crc, TASK-752): normalizar, tipar e validar. A forma
 * guardada é a limpa: CPF e CNPJ só dígitos, celular `+55` + DDD + 9 dígitos, e-mail e chave aleatória em minúsculas.
 */
class PixKeyTest extends TestCase
{
    private const UUID = '123e4567-e89b-12d3-a456-426614174000';

    /** @return array<string, array{?string}> */
    public static function emptyValues(): array
    {
        return [
            'null' => [null],
            'vazio' => [''],
            'só espaços' => ['   '],
            'tabulação e quebra de linha' => ["\t\n "],
        ];
    }

    /** @dataProvider emptyValues */
    public function test_normalize_turns_an_empty_value_into_null(?string $raw): void
    {
        $this->assertNull(PixKey::normalize($raw));
    }

    public function test_normalize_trims_and_lowercases_an_email(): void
    {
        $this->assertSame('ana@example.com', PixKey::normalize('  Ana@Example.COM '));
    }

    public function test_normalize_lowercases_a_random_key_in_any_case(): void
    {
        $this->assertSame(self::UUID, PixKey::normalize(' '.strtoupper(self::UUID).' '));
    }

    public function test_normalize_only_trims_everything_else_and_never_cleans_the_mask(): void
    {
        $this->assertSame('52998224725', PixKey::normalize(' 52998224725 '));
        $this->assertSame('529.982.247-25', PixKey::normalize('529.982.247-25'));
        $this->assertSame('(71) 99999-9999', PixKey::normalize('(71) 99999-9999'));
        // Texto livre não é minúsculo à força: só e-mail e chave aleatória são.
        $this->assertSame('Minha Chave', PixKey::normalize('Minha Chave'));
    }

    /**
     * Valores conhecidos de fora do projeto (CPFs de exemplo muito usados e o CNPJ do Banco do Brasil), para a conta
     * dos dígitos verificadores não ser conferida só contra ela mesma.
     *
     * @return array<string, array{string, string}>
     */
    public static function validKeys(): array
    {
        return [
            'CPF' => ['52998224725', 'cpf'],
            'CPF com dígito verificador 0' => ['12345678909', 'cpf'],
            'outro CPF' => ['11144477735', 'cpf'],
            'CNPJ' => ['11222333000181', 'cnpj'],
            'outro CNPJ' => ['11444777000161', 'cnpj'],
            'CNPJ do Banco do Brasil' => ['00000000000191', 'cnpj'],
            'celular' => ['+5571999999999', 'phone'],
            'celular com DDD 11' => ['+5511987654321', 'phone'],
            'e-mail' => ['ana@example.com', 'email'],
            'e-mail com ponto e mais' => ['ana.silva+pix@example.com.br', 'email'],
            'e-mail com sublinhado e hífen' => ['ana_silva-1@mail-server.example.com', 'email'],
            'e-mail com todos os símbolos permitidos' => ["a!b#c\$d%e&f'g*h+i/j=k?l^m_n`o{p|q}r~s-t@example.com", 'email'],
            'chave aleatória' => [self::UUID, 'random'],
        ];
    }

    /** @dataProvider validKeys */
    public function test_type_recognizes_each_valid_key(string $key, string $type): void
    {
        $this->assertSame($type, PixKey::type($key));
    }

    /** @return array<string, array{string}> */
    public static function invalidKeys(): array
    {
        $email77 = str_repeat('a', 50).'@'.str_repeat('b', 22).'.com';
        $email78 = str_repeat('a', 51).'@'.str_repeat('b', 22).'.com';

        return [
            'CPF com dígito verificador errado' => ['52998224726'],
            'CPF com todos os dígitos iguais' => ['11111111111'],
            'CPF com zeros' => ['00000000000'],
            'CPF curto' => ['5299822472'],
            'CPF com pontuação' => ['529.982.247-25'],
            'CNPJ com dígito verificador errado' => ['11222333000182'],
            'CNPJ com todos os dígitos iguais' => ['00000000000000'],
            'CNPJ com pontuação' => ['11.222.333/0001-81'],
            'celular curto' => ['+557199999999'],
            'celular sem o 9' => ['+5571899999999'],
            'celular sem o +55' => ['71999999999'],
            'celular com DDD terminado em zero' => ['+5510999999999'],
            'celular com DDD começado em zero' => ['+5501999999999'],
            'celular com máscara' => ['(71) 99999-9999'],
            'celular fixo (8 dígitos)' => ['+557133334444'],
            'e-mail sem domínio' => ['ana@'],
            'e-mail com espaço no meio' => ['ana silva@example.com'],
            // O `filter_var` aceita estes quatro; o banco recusa o código gerado com eles (TASK-765, item 179 do backlog).
            'e-mail com a parte local entre aspas' => ['"ana"@example.com'],
            'e-mail com aspas e barra invertida' => ['"a\"b"@example.com'],
            'e-mail com caractere de controle' => ["\"a\x01b\"@example.com"],
            'e-mail com domínio entre colchetes' => ['ana@[192.168.0.1]'],
            'e-mail de 78 caracteres' => [$email78],
            'chave aleatória curta' => ['123e4567-e89b-12d3-a456-42661417400'],
            'chave aleatória sem hífens' => ['123e4567e89b12d3a456426614174000'],
            'texto livre' => ['minha chave pix'],
            'texto livre com @ e espaço' => ['@minha chave'],
        ];
    }

    /** @dataProvider invalidKeys */
    public function test_type_rejects_each_invalid_key(string $key): void
    {
        $this->assertNull(PixKey::type($key));
    }

    /**
     * `type()` recebe a chave já normalizada, mas é público: com `$` as regex deixariam passar um `\n` final se um
     * chamador futuro esquecesse o `trim` (TASK-765, item 179 do backlog). `isValid` e `status` aparam antes e seguem
     * aceitando a chave.
     *
     * @return array<string, array{string}>
     */
    public static function keysWithATrailingNewline(): array
    {
        return [
            'CPF' => ["52998224725\n"],
            'CNPJ' => ["11222333000181\n"],
            'celular' => ["+5571999999999\n"],
            'chave aleatória' => [self::UUID."\n"],
            'e-mail' => ["ana@example.com\n"],
        ];
    }

    /** @dataProvider keysWithATrailingNewline */
    public function test_type_rejects_a_trailing_newline_without_normalizing(string $key): void
    {
        $this->assertNull(PixKey::type($key));
        $this->assertTrue(PixKey::isValid($key), 'isValid apara a chave antes de julgar.');
    }

    public function test_email_accepts_exactly_77_characters_and_rejects_78(): void
    {
        $email77 = str_repeat('a', 50).'@'.str_repeat('b', 22).'.com';

        $this->assertSame(77, strlen($email77));
        $this->assertSame('email', PixKey::type($email77));
        $this->assertNull(PixKey::type($email77.'x'));
    }

    public function test_type_of_nothing_is_null(): void
    {
        $this->assertNull(PixKey::type(null));
        $this->assertNull(PixKey::type(''));
    }

    /** @return array<string, array{?string}> */
    public static function emptyOrNull(): array
    {
        return self::emptyValues();
    }

    /** @dataProvider emptyOrNull */
    public function test_status_is_none_for_an_empty_key(?string $raw): void
    {
        $this->assertSame('none', PixKey::status($raw));
        $this->assertFalse(PixKey::isValid($raw));
    }

    /** @dataProvider validKeys */
    public function test_status_is_ok_for_a_valid_key(string $key): void
    {
        $this->assertSame('ok', PixKey::status($key));
        $this->assertTrue(PixKey::isValid($key));
    }

    /** @dataProvider invalidKeys */
    public function test_status_is_invalid_for_an_invalid_key(string $key): void
    {
        $this->assertSame('invalid', PixKey::status($key));
        $this->assertFalse(PixKey::isValid($key));
    }

    public function test_status_and_is_valid_normalize_before_judging(): void
    {
        // Um e-mail antigo gravado com maiúsculas e espaços, e uma chave aleatória em maiúsculas, estão certos: o
        // gerador manda a forma minúscula e o aviso do topo não pode acusar quem está certo.
        $this->assertSame('ok', PixKey::status('  Ana@Example.COM '));
        $this->assertTrue(PixKey::isValid('  Ana@Example.COM '));
        $this->assertSame('ok', PixKey::status(strtoupper(self::UUID)));
        $this->assertSame('ok', PixKey::status(' 52998224725 '));
    }
}
