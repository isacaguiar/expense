<?php

declare(strict_types=1);

/**
 * Teste de `site/tools/conferir-rateio.php`. Sem PHPUnit: sai com 1 na primeira falha.
 * Uso: php site/tools/tests/conferir-rateio-test.php
 */

require __DIR__ . '/../conferir-rateio.php';

$total = 0;

function assert_igual(mixed $esperado, mixed $obtido, string $nome): void
{
    global $total;
    $total++;

    if ($esperado !== $obtido) {
        fwrite(STDERR, "FALHA $nome\n  esperado: " . json_encode($esperado) . "\n  obtido:   " . json_encode($obtido) . "\n");
        exit(1);
    }
}

function assert_contem(string $trecho, array $mensagens, string $nome): void
{
    global $total;
    $total++;

    foreach ($mensagens as $mensagem) {
        if (str_contains($mensagem, $trecho)) {
            return;
        }
    }

    fwrite(STDERR, "FALHA $nome\n  esperava uma mensagem com \"$trecho\"; obtido: " . json_encode($mensagens, JSON_UNESCAPED_UNICODE) . "\n");
    exit(1);
}

function fixture(string $nome): array
{
    return json_decode((string) file_get_contents(__DIR__ . '/fixtures/' . $nome), true, 512, JSON_THROW_ON_ERROR);
}

// A viagem de quatro pessoas do guia: saldos e transferências conferem.
$viagem = fixture('rateio-viagem-ok.json');
assert_igual(['Ana' => 300.0, 'Bruno' => 100.0, 'Carla' => -160.0, 'Diego' => -240.0], rateio_saldos($viagem), 'saldos da viagem');
assert_igual([], rateio_conferir($viagem), 'viagem correta não tem erro');

// Uma transferência a menos deixa o saldo de Carla sem quitar.
assert_contem('não quita', rateio_conferir(fixture('rateio-viagem-erro.json')), 'transferência errada reprova');

// R$ 100,00 entre 3 não fecha em centavos: reprova em vez de arredondar em silêncio.
assert_contem('divisão inexata', rateio_conferir(fixture('rateio-divisao-inexata.json')), 'divisão inexata reprova');

// Despesa de parte do grupo: quem não participou fica com saldo zero.
$parcial = fixture('rateio-parcial-ok.json');
assert_igual(['Ana' => 150.0, 'Bruno' => -150.0, 'Carla' => 0.0], rateio_saldos($parcial), 'saldos do passeio parcial');
assert_igual([], rateio_conferir($parcial), 'passeio parcial correto não tem erro');

// Nome fora de `pessoas`.
$desconhecido = $viagem;
$desconhecido['despesas'][0]['pagou'] = 'Eduardo';
assert_contem('pessoa desconhecida', rateio_conferir($desconhecido), 'nome fora da lista reprova');

echo "OK $total/$total\n";
