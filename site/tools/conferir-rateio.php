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
 * A parte de cada participante é `valor / participantes` e precisa fechar em centavos (`CycleSummaryService`
 * arredonda por pessoa; um guia não ensina arredondamento, então um exemplo com divisão inexata é reprovado).
 * As contas são feitas em centavos inteiros.
 *
 * O que o conferidor garante: o saldo líquido de cada pessoa e que as transferências do exemplo o quitam. O que
 * ele NÃO garante: que a lista de transferências seja a que o app mostra. O app liquida PAR A PAR
 * (`CycleSummaryService`, "Liquidação par-a-par"): cada par de pessoas vira no máximo uma transferência, sem
 * minimizar o total. `rateio_par_a_par()` calcula essa lista e a CLI a imprime numa NOTA quando o exemplo mostra
 * outra; o texto do guia tem de dizer que o acerto é simplificado (checklist, item 3).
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
 * Acerto que o app mostraria: liquidação par a par (`CycleSummaryService`). Para cada par (na ordem de `pessoas`),
 * neta o que um pagou pelo outro contra o inverso; o que sobra vira uma transferência na direção líquida.
 * Supõe um exemplo já validado e com divisão exata.
 *
 * @param array<string, mixed> $dados
 * @return list<array{de: string, para: string, valor: float}>
 */
function rateio_par_a_par(array $dados): array
{
    $deve = [];

    foreach ($dados['despesas'] ?? [] as $despesa) {
        $parte = intdiv(rateio_centavos($despesa['valor']), max(1, count($despesa['participantes'])));

        foreach ($despesa['participantes'] as $participante) {
            if ($participante !== $despesa['pagou']) {
                $deve[$despesa['pagou']][$participante] = ($deve[$despesa['pagou']][$participante] ?? 0) + $parte;
            }
        }
    }

    $acerto = [];
    $pessoas = array_values($dados['pessoas'] ?? []);

    foreach ($pessoas as $i => $a) {
        foreach (array_slice($pessoas, $i + 1) as $b) {
            $liquido = ($deve[$a][$b] ?? 0) - ($deve[$b][$a] ?? 0);

            if ($liquido > 0) {
                $acerto[] = ['de' => $b, 'para' => $a, 'valor' => (float) ($liquido / 100)];
            } elseif ($liquido < 0) {
                $acerto[] = ['de' => $a, 'para' => $b, 'valor' => (float) (-$liquido / 100)];
            }
        }
    }

    return $acerto;
}

/**
 * Erros de forma da entrada, antes de qualquer conta: um exemplo malformado nunca "fecha".
 * Valor é número maior que zero com no máximo 2 casas (texto, negativo, zero e fração de centavo reprovam).
 *
 * @param array<string, mixed> $dados
 * @return list<string>
 */
function rateio_validar_entrada(array $dados): array
{
    $erros = [];

    foreach (array_diff(array_keys($dados), ['pessoas', 'despesas', 'transferencias']) as $chave) {
        $erros[] = "formato inválido: chave desconhecida \"$chave\"";
    }

    $pessoas = $dados['pessoas'] ?? [];
    $despesas = $dados['despesas'] ?? [];

    if (!is_array($pessoas) || !is_array($despesas) || $pessoas === [] || $despesas === []) {
        $erros[] = 'exemplo vazio: precisa de pessoas e de despesas';

        return $erros;
    }

    if (count(array_unique(array_map('strval', $pessoas))) !== count($pessoas)) {
        $erros[] = 'pessoa repetida em pessoas';
    }

    $valor = static function (mixed $v, string $onde) use (&$erros): void {
        if ((!is_int($v) && !is_float($v)) || $v <= 0) {
            $erros[] = "valor inválido em $onde (precisa ser número maior que zero)";
        } elseif (abs($v * 100 - round($v * 100)) > 1e-6) {
            $erros[] = "valor com mais de 2 casas em $onde";
        }
    };

    foreach ($despesas as $i => $despesa) {
        $onde = "despesa $i";
        $participantes = is_array($despesa) ? ($despesa['participantes'] ?? null) : null;

        if (
            !is_array($despesa) || !is_string($despesa['descricao'] ?? null) || !is_string($despesa['pagou'] ?? null)
            || !array_key_exists('valor', $despesa) || !is_array($participantes) || $participantes === []
            || array_filter($participantes, 'is_string') !== $participantes
        ) {
            $erros[] = "formato inválido em $onde (descricao, pagou, valor e participantes)";
            continue;
        }

        $valor($despesa['valor'], $onde);

        if (count(array_unique($participantes)) !== count($participantes)) {
            $erros[] = "participante repetido em $onde";
        }
    }

    foreach ($dados['transferencias'] ?? [] as $i => $transferencia) {
        $onde = "transferência $i";

        if (!is_array($transferencia) || !is_string($transferencia['de'] ?? null) || !is_string($transferencia['para'] ?? null) || !array_key_exists('valor', $transferencia)) {
            $erros[] = "formato inválido em $onde (de, para e valor)";
            continue;
        }

        $valor($transferencia['valor'], $onde);

        if ($transferencia['de'] === $transferencia['para']) {
            $erros[] = "$onde é de uma pessoa para si mesma";
        }
    }

    return $erros;
}

/**
 * Erros do exemplo; lista vazia significa que ele fecha.
 *
 * @param array<string, mixed> $dados
 * @return list<string>
 */
function rateio_conferir(array $dados): array
{
    $erros = rateio_validar_entrada($dados);

    if ($erros !== []) {
        return $erros;
    }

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

    if (!is_array($dados)) {
        fwrite(STDERR, "o JSON precisa ser um objeto\n");
        exit(2);
    }

    $erros = rateio_conferir($dados);

    foreach ($erros as $erro) {
        echo "FALHA $erro\n";
    }

    echo $erros === [] ? "OK exemplo fecha\n" : '== ' . count($erros) . " erro(s)\n";

    if ($erros === []) {
        $app = rateio_par_a_par($dados);
        $mostradas = array_map(static fn (array $t): array => [$t['de'], $t['para'], rateio_centavos($t['valor'])], $dados['transferencias'] ?? []);
        $doApp = array_map(static fn (array $t): array => [$t['de'], $t['para'], rateio_centavos($t['valor'])], $app);
        sort($mostradas);
        sort($doApp);

        if ($mostradas !== $doApp) {
            echo "NOTA o app liquida par a par e mostraria " . count($app) . " transferência(s) para este exemplo (o texto do guia deve dizer que o acerto dele é simplificado):\n";

            foreach ($app as $t) {
                printf("NOTA   %s → %s: R$ %s\n", $t['de'], $t['para'], number_format($t['valor'], 2, ',', '.'));
            }
        }
    }

    exit($erros === [] ? 0 : 1);
}
