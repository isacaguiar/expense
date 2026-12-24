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

function afirmar_texto(string $trecho, string $texto, string $nome): void
{
    assert_contem($trecho, [$texto], $nome);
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

// Entradas de dinheiro inválidas nunca "fecham" (achado I1 da revisão final).
$base = $viagem;
$com = static function (callable $muda) use ($base): array {
    $d = $base;
    $muda($d);

    return $d;
};

assert_contem('participante repetido', rateio_conferir($com(static function (array &$d): void { $d['despesas'][0]['participantes'][] = 'Bruno'; })), 'participante duplicado reprova');
assert_contem('valor inválido', rateio_conferir($com(static function (array &$d): void { $d['despesas'][0]['valor'] = -700; })), 'despesa negativa reprova');
assert_contem('valor inválido', rateio_conferir($com(static function (array &$d): void { $d['despesas'][0]['valor'] = 0; })), 'despesa zero reprova');
assert_contem('valor inválido', rateio_conferir($com(static function (array &$d): void { $d['transferencias'][0]['valor'] = -160; })), 'transferência negativa reprova');
assert_contem('valor inválido', rateio_conferir($com(static function (array &$d): void { $d['transferencias'][0]['valor'] = '160'; })), 'valor em texto reprova');
assert_contem('mais de 2 casas', rateio_conferir($com(static function (array &$d): void { $d['despesas'][0]['valor'] = 700.004; })), 'despesa com 3 casas reprova');
assert_contem('mais de 2 casas', rateio_conferir($com(static function (array &$d): void { $d['transferencias'][0]['valor'] = 160.004; })), 'transferência com 3 casas reprova');
assert_contem('para si mesma', rateio_conferir($com(static function (array &$d): void { $d['transferencias'][] = ['de' => 'Ana', 'para' => 'Ana', 'valor' => 30]; })), 'transferência para si mesmo reprova');
assert_contem('pessoa repetida', rateio_conferir($com(static function (array &$d): void { $d['pessoas'][] = 'Ana'; })), 'pessoa repetida reprova');
assert_contem('exemplo vazio', rateio_conferir([]), 'exemplo vazio reprova');
assert_contem('exemplo vazio', rateio_conferir(['pessoas' => ['Ana', 'Bruno']]), 'exemplo sem despesas reprova');
assert_contem('formato inválido', rateio_conferir(['pessoas' => ['Ana'], 'despesa' => []]), 'chave digitada errada reprova');
assert_contem('formato inválido', rateio_conferir($com(static function (array &$d): void { unset($d['despesas'][0]['participantes']); })), 'despesa sem participantes reprova');

// O app liquida par a par (CycleSummaryService), não pela lista mínima: o conferidor sabe calcular essa lista (achado I2).
assert_igual(
    [
        ['de' => 'Bruno', 'para' => 'Ana', 'valor' => 50.0],
        ['de' => 'Carla', 'para' => 'Ana', 'valor' => 115.0],
        ['de' => 'Diego', 'para' => 'Ana', 'valor' => 135.0],
        ['de' => 'Carla', 'para' => 'Bruno', 'valor' => 65.0],
        ['de' => 'Diego', 'para' => 'Bruno', 'valor' => 85.0],
        ['de' => 'Diego', 'para' => 'Carla', 'valor' => 20.0],
    ],
    rateio_par_a_par($viagem),
    'liquidação par a par da viagem'
);

// A CLI avisa (NOTA, sem reprovar) quando o acerto do exemplo não é o que o app mostraria.
$saida = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../conferir-rateio.php') . ' ' . escapeshellarg(__DIR__ . '/fixtures/rateio-viagem-ok.json'));
afirmar_texto('OK exemplo fecha', $saida, 'CLI aprova a viagem');
afirmar_texto('NOTA', $saida, 'CLI avisa que o app mostraria outra lista');
afirmar_texto('Diego → Carla', $saida, 'CLI lista o acerto par a par do app');

echo "OK $total/$total\n";
