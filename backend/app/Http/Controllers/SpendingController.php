<?php

namespace App\Http\Controllers;

use App\Services\PersonalSpendingService;
use App\Support\SpendingCategory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * `GET /api/me/spending`: "Meus gastos", a visão privada do mês do usuário autenticado, com as cotas dos
 * grupos de que ele é membro e os lançamentos privados dele (feature 20261206-controle-de-gastos-pessoais,
 * plan §1.1, TASK-714).
 *
 * Controller fino: valida a consulta e formata; a consolidação, os filtros, os totais e a página são do
 * `PersonalSpendingService`, que trabalha em centavos. Aqui os valores saem em reais com 2 casas. O escopo é
 * o do token: não há id de usuário na rota nem no corpo, então não existe caminho para ler dado alheio.
 */
class SpendingController extends Controller
{
    /** Primeiro mês aceito: limita a consulta, que a API não deixa varrer um intervalo arbitrário (plan D3). */
    private const FIRST_MONTH = '2020-01';

    public function __construct(private readonly PersonalSpendingService $spending) {}

    public function index(Request $request): JsonResponse
    {
        $user = auth('api')->user();

        // O `jwt.auth` já barra quem não tem token; se a conta deixou de existir no meio do caminho, 401 em
        // vez de um erro na consulta (mesmo cuidado do `OverviewController`).
        abort_unless($user, 401);

        $currentMonth = Carbon::now()->format('Y-m');

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m', 'after_or_equal:'.self::FIRST_MONTH, 'before_or_equal:'.$currentMonth],
            'origin' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:20'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ], [
            'month.required' => 'Informe o mês no formato AAAA-MM.',
            'month.date_format' => 'Informe o mês no formato AAAA-MM.',
            'month.after_or_equal' => 'Informe um mês a partir de janeiro de 2020.',
            'month.before_or_equal' => 'Informe o mês atual ou um mês anterior.',
        ]);

        $start = Carbon::createFromFormat('!Y-m', $data['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth()->startOfDay();

        $view = $this->spending->view(
            $user,
            $start,
            $end,
            $data['origin'] ?? null,
            $data['category'] ?? null,
            (int) ($data['page'] ?? 1),
            (int) ($data['per_page'] ?? PersonalSpendingService::DEFAULT_PER_PAGE),
        );

        return response()->json([
            'month' => $data['month'],
            'categories' => SpendingCategory::all(),
            'total' => self::reais($view['total_cents']),
            'by_category' => array_map(fn (array $row) => [
                'category' => $row['category'],
                'label' => SpendingCategory::label($row['category'] === SpendingCategory::NONE ? null : $row['category']),
                'total' => self::reais($row['total_cents']),
            ], $view['by_category']),
            'items' => array_map(self::present(...), $view['items']),
            'page' => $view['page'],
            'per_page' => $view['per_page'],
            'total_items' => $view['total_items'],
            'origins' => $view['origins'],
        ]);
    }

    /**
     * O item no formato da API (valor em reais, com o rótulo da categoria). Compartilhado com as rotas de
     * lançamento privado, para criar, editar e listar devolverem o mesmo contrato.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function present(array $item): array
    {
        return [
            'key' => $item['key'],
            'kind' => $item['kind'],
            'expense_id' => $item['expense_id'],
            'personal_id' => $item['personal_id'],
            'description' => $item['description'],
            'date' => $item['date'],
            'amount' => self::reais($item['amount_cents']),
            'category' => $item['category'],
            'category_label' => SpendingCategory::label($item['category']),
            // Categoria sugerida da despesa (feature 20261211-categoria-sugerida-da-despesa, plan §3): só a cota
            // de grupo a tem; a tela a usa para oferecer "Voltar à sugerida".
            'suggested_category' => $item['suggested_category'] ?? null,
            'suggested_category_label' => ($item['suggested_category'] ?? null) !== null
                ? SpendingCategory::label($item['suggested_category'])
                : null,
            'origin' => $item['origin'],
            'installment' => $item['installment'],
            // Tipo da despesa (feature 20261213-meus-gastos-tipo-de-despesa, plan §3): `null` quando desconhecido.
            'expense_type' => $item['expense_type'] ?? null,
            'expense_type_label' => PersonalSpendingService::typeLabel($item['expense_type'] ?? null),
            // Só o lançamento individual: o que o diálogo precisa para editar e as travas de edição e exclusão.
            'personal' => $item['personal'] ?? null,
        ];
    }

    private static function reais(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
