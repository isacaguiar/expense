<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // `GET /me/overview` calcula o ciclo de cada grupo do usuário: limite
        // próprio, por usuário (o `api` acima, com o guard padrão `web`, acaba
        // chaveando por IP). Ver
        // docs/feature/concluidas/202610/20261010-painel-financeiro-pessoal/specify.md §5 (D10).
        //
        // Mesmo declarado depois do `jwt.auth` na rota, o `ThrottleRequests`
        // roda ANTES dele: o `middlewarePriority` do Kernel o ordena à frente
        // do `SubstituteBindings`, e o middleware do Tymon não está na lista.
        // Por isso o limiter resolve o usuário do token por conta própria e
        // não conta quem não tem token válido — o `jwt.auth` devolve 401 logo
        // em seguida, e uma chamada sem token não gasta o limite de ninguém.
        RateLimiter::for('overview', function (Request $request) {
            $userId = $request->user('api')?->id;

            return $userId ? Limit::perMinute(30)->by($userId) : Limit::none();
        });

        // "Meus gastos" (`/me/spending` e, nas tarefas seguintes, os lançamentos e a classificação): limite por
        // usuário, 30 por minuto, o mesmo molde do `overview` e pelo mesmo motivo. A consulta consolida o mês de
        // todos os grupos do usuário, e o `api` global chaveia por IP. Quem não tem token válido não gasta o
        // limite de ninguém (o `jwt.auth` devolve 401 depois). Feature 20261206-controle-de-gastos-pessoais,
        // plan §1.1.
        RateLimiter::for('spending', function (Request $request) {
            $userId = $request->user('api')?->id;

            return $userId ? Limit::perMinute(30)->by('spending:'.$userId) : Limit::none();
        });

        // Desativar e excluir a própria conta (`/user/deactivate`, `DELETE /user`, `/user/account-impact`): 5 por
        // minuto por usuário, o que barra o chute de senha na confirmação. Como `overview` e `spending`, resolve o
        // usuário do token por conta própria (o `ThrottleRequests` roda antes do `jwt.auth`) e uma chamada sem
        // token não gasta o limite de ninguém. Feature 20261116-exclusao-de-conta, plan §4.
        RateLimiter::for('account', function (Request $request) {
            $userId = $request->user('api')?->id;

            return $userId ? Limit::perMinute(5)->by('account:'.$userId) : Limit::none();
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
