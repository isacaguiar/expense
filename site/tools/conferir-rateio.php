<?php

declare(strict_types=1);

/**
 * Confere os exemplos numéricos de um guia (docs/editorial, `revisor`).
 *
 * Uso: php site/tools/conferir-rateio.php <exemplo.json>
 * Saída: 0 se o exemplo fecha, 1 se reprova (uma mensagem por linha), 2 se a chamada está errada.
 *
 * Entrada:
 *   {"pessoas": ["Ana", ...],
 *    "despesas": [{"descricao": "...", "pagou": "Ana", "valor": 700, "participantes": ["Ana", ...]}],
 *    "transferencias": [{"de": "Carla", "para": "Ana", "valor": 160}]}
 *
 * A regra espelha o app: a parte de cada participante é `valor / participantes` e precisa fechar em
 * centavos (`CycleSummaryService` arredonda por pessoa; um guia não ensina arredondamento, então um
 * exemplo com divisão inexata é reprovado). As contas são feitas em centavos inteiros.
 */

/** Reais para centavos inteiros, sem acumular erro de ponto flutuante. */
function rateio_centavos(int|float $reais): int
{
    return (int) round($reais * 100);
}

/**
 * Saldo de cada pessoa em reais, 2 casas: positivo recebe, negativo deve.
 * Quem pagou ganha o valor; cada participante perde a sua parte (`intdiv`: o resto de uma divisão
 * inexata é denunciado por `rateio_conferir`, não distribuído aqui).
 *
 * @param array<string, mixed> $dados
 * @return array<string, float>
 */
function rateio_saldos(array $dados): array
{
    $saldos = [];

    foreach ($dados['pessoas'] ?? [] as $pessoa) {
        $saldos[$pessoa] = 0;
    }

    foreach ($dados['despesas'] ?? [] as $despesa) {
        $valor = rateio_centavos($despesa['valor']);
        $participantes = $despesa['participantes'];
        $parte = intdiv($valor, max(1, count($participantes)));
        $saldos[$despesa['pagou']] = ($saldos[$despesa['pagou']] ?? 0) + $valor;

        foreach ($participantes as $participante) {
            $saldos[$participante] = ($saldos[$participante] ?? 0) - $parte;
        }
    }

    return array_map(static fn (int $centavos): float => $centavos / 100, $saldos);
}

/**
 * Erros do exemplo; lista vazia significa que ele fecha.
 *
 * @param array<string, mixed> $dados
 * @return list<string>
 */
function rateio_conferir(array $dados): array
{
    $erros = [];
    $pessoas = $dados['pessoas'] ?? [];
    $citados = [];

    foreach ($dados['despesas'] ?? [] as $despesa) {
        $citados[] = $despesa['pagou'];
        array_push($citados, ...$despesa['participantes']);
    }

    foreach ($dados['transferencias'] ?? [] as $transferencia) {
        array_push($citados, $transferencia['de'], $transferencia['para']);
    }

    foreach (array_unique($citados) as $nome) {
        if (!in_array($nome, $pessoas, true)) {
            $erros[] = "pessoa desconhecida: $nome";
        }
    }

    if ($erros !== []) {
        return $erros;
    }

    foreach ($dados['despesas'] ?? [] as $despesa) {
        $participantes = count($despesa['participantes']);

        if ($participantes === 0 || rateio_centavos($despesa['valor']) % $participantes !== 0) {
            $erros[] = "divisão inexata: {$despesa['descricao']} ({$despesa['valor']} entre $participantes)";
        }
    }

    if ($erros !== []) {
        return $erros;
    }

    $saldos = rateio_saldos($dados);

    if (rateio_centavos(array_sum($saldos)) !== 0) {
        $erros[] = 'os saldos não somam zero';
    }

    $liquido = array_fill_keys($pessoas, 0);

    foreach ($dados['transferencias'] ?? [] as $transferencia) {
        $valor = rateio_centavos($transferencia['valor']);
        $liquido[$transferencia['de']] -= $valor;
        $liquido[$transferencia['para']] += $valor;
    }

    foreach ($saldos as $pessoa => $saldo) {
        // Quem recebe tem saldo positivo e as transferências somam a seu favor; quem deve, o contrário.
        // Logo, depois das transferências, saldo e valor líquido recebido têm de ser iguais.
        if (rateio_centavos($saldo) !== $liquido[$pessoa]) {
            $erros[] = sprintf(
                'a transferência não quita %s: saldo %.2f, transferências %.2f',
                $pessoa,
                $saldo,
                $liquido[$pessoa] / 100
            );
        }
    }

    return $erros;
}

// Modo CLI: só quando este arquivo é o script principal (o teste dá `require` sem rodar a CLI).
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $arquivo = $argv[1] ?? '';

    if ($arquivo === '' || !is_file($arquivo)) {
        fwrite(STDERR, "uso: php site/tools/conferir-rateio.php <exemplo.json>\n");
        exit(2);
    }

    try {
        $dados = json_decode((string) file_get_contents($arquivo), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $erro) {
        fwrite(STDERR, 'JSON inválido: ' . $erro->getMessage() . "\n");
        exit(2);
    }

    $erros = rateio_conferir($dados);

    foreach ($erros as $erro) {
        echo "FALHA $erro\n";
    }

    echo $erros === [] ? "OK exemplo fecha\n" : '== ' . count($erros) . " erro(s)\n";
    exit($erros === [] ? 0 : 1);
}
