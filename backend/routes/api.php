<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExpenseClassificationController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupExpenseReportController;
use App\Http\Controllers\GroupInvitationController;
use App\Http\Controllers\GroupMemberController;
use App\Http\Controllers\GroupMemberResponsibleController;
use App\Http\Controllers\GroupPaysForController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MyInvitationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\PersonalExpenseController;
use App\Http\Controllers\PixController;
use App\Http\Controllers\PreRegisterController;
use App\Http\Controllers\ProofDownloadController;
use App\Http\Controllers\QuotaPayoffController;
use App\Http\Controllers\QuotaPrepaymentController;
use App\Http\Controllers\SettlementDecisionController;
use App\Http\Controllers\SpendingController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserPhotoController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/invitations/verify', [InvitationController::class, 'verify']);
Route::post('/forgot-password', [InvitationController::class, 'forgotPassword']);
Route::get('/auth/google/login', [GoogleAuthController::class, 'loginRedirect']);
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback']);
Route::get('/auth/google/exchange', [GoogleAuthController::class, 'exchangeLoginCode']);

// Auto-cadastro publico: formulario -> codigo por e-mail -> conta criada e ja
// autenticada. O POST /register acima continua intacto (contrato existente,
// docs/sdd/00-constitution.md 4.1). O throttle por IP e camada extra sobre o
// limiter global de 60/min; o cooldown por e-mail vive em last_sent_at.
Route::post('/pre-register', [PreRegisterController::class, 'store'])->middleware('throttle:10,1');
Route::post('/pre-register/verify', [PreRegisterController::class, 'verify'])->middleware('throttle:10,1');
Route::post('/pre-register/resend', [PreRegisterController::class, 'resend'])->middleware('throttle:5,1');

Route::middleware(['jwt.auth', 'account.active'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/me/overview', [OverviewController::class, 'show'])->middleware('throttle:overview');
    Route::get('/me/spending', [SpendingController::class, 'index'])->middleware('throttle:spending');
    Route::put('/me/spending/classifications/{expenseId}', [ExpenseClassificationController::class, 'update'])->middleware('throttle:spending')->where('expenseId', '[0-9]{1,18}');
    Route::post('/me/personal-expenses', [PersonalExpenseController::class, 'store'])->middleware('throttle:spending');
    Route::put('/me/personal-expenses/{id}', [PersonalExpenseController::class, 'update'])->middleware('throttle:spending')->where('id', '[0-9]{1,18}');
    Route::delete('/me/personal-expenses/{id}', [PersonalExpenseController::class, 'destroy'])->middleware('throttle:spending')->where('id', '[0-9]{1,18}');
    Route::get('/me/invitations', [MyInvitationController::class, 'index']);
    Route::post('/me/invitations/{invitationId}/accept', [MyInvitationController::class, 'accept']);
    Route::post('/me/invitations/{invitationId}/decline', [MyInvitationController::class, 'decline']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/user/pix', [UserController::class, 'atualizarPix']);
    Route::put('/user/profile', [UserController::class, 'updateProfile']);
    Route::put('/user/password', [UserController::class, 'changePassword']);
    Route::post('/user/photo', [UserController::class, 'uploadPhoto']);
    Route::delete('/user/photo', [UserController::class, 'deletePhoto']);
    Route::delete('/user', [AccountController::class, 'destroy'])->middleware('throttle:account');
    Route::post('/user/deactivate', [AccountController::class, 'deactivate'])->middleware('throttle:account');
    Route::get('/user/account-impact', [AccountController::class, 'impact'])->middleware('throttle:account');
    Route::get('/user/google/redirect-url', [GoogleAuthController::class, 'redirectUrl']);
    Route::get('/pix/generate', [PixController::class, 'gerarPix']);

    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read', [NotificationController::class, 'markRead']);

    Route::apiResource('groups', GroupController::class);

    Route::prefix('groups/{groupId}/members')->group(function () {
        Route::get('/', [GroupMemberController::class, 'index']);
        Route::post('/', [GroupMemberController::class, 'store']);
        Route::delete('/{userId}', [GroupMemberController::class, 'destroy']);
        // Só `PUT`: a lista vazia desfaz tudo, não há `DELETE` (feature 20261109-responsavel-do-devedor).
        Route::put('/{userId}/responsibles', [GroupMemberResponsibleController::class, 'update']);
    });

    // O responsável se declara, sem o aceite do devedor (feature 20261110-quem-paga-se-declara-e-credor-recusa).
    // Sempre sobre quem chama: não há `userId` na rota. Só `PUT`: a lista vazia larga todos os papéis.
    Route::put('/groups/{groupId}/me/pays-for', [GroupPaysForController::class, 'update']);

    Route::prefix('groups/{groupId}/invitations')->group(function () {
        Route::get('/', [GroupInvitationController::class, 'index']);
        Route::delete('/{invitationId}', [GroupInvitationController::class, 'destroy']);
    });

    // Sem `index`: o controller não o implementa (a listagem é por grupo, `indexByGroup`), e rota
    // registrada sem método dá 500 (Constitution §2.4; bugfix 20261103-get-expenses-sem-index-no-controller).
    Route::apiResource('expenses', ExpenseController::class)->except('index');
    Route::post('/expenses/{expenseId}/stop-recurrence', [ExpenseController::class, 'stopRecurrence']);
    Route::post('/expenses/{expenseId}/pay', [ExpenseController::class, 'pay']);
    Route::post('/expenses/{expenseId}/unpay', [ExpenseController::class, 'unpay']);
    Route::post('/expenses/{expenseId}/undo-purchase', [ExpenseController::class, 'undoPurchase']);
    Route::post('/expenses/{expenseId}/payment-proof', [ExpenseController::class, 'updatePaymentProof']);
    // Adiantamento de parcela: o devedor paga a parte dele antes de o ciclo fechar (feature 20261129-adiantamento-de-parcela).
    Route::post('/expenses/{expenseId}/prepayment', [QuotaPrepaymentController::class, 'store']);
    Route::delete('/expenses/{expenseId}/prepayment', [QuotaPrepaymentController::class, 'destroy']);
    Route::post('/expenses/{expenseId}/prepayment/accept', [QuotaPrepaymentController::class, 'accept']);
    Route::post('/expenses/{expenseId}/prepayment/refuse', [QuotaPrepaymentController::class, 'refuse']);
    Route::get('/expenses/{expenseId}/payoff', [QuotaPayoffController::class, 'quote']);
    Route::post('/expenses/{expenseId}/payoff', [QuotaPayoffController::class, 'store']);
    Route::delete('/expenses/{expenseId}/payoff', [QuotaPayoffController::class, 'destroy']);
    Route::post('/expenses/{expenseId}/payoff/accept', [QuotaPayoffController::class, 'accept']);
    Route::post('/expenses/{expenseId}/payoff/refuse', [QuotaPayoffController::class, 'refuse']);
    Route::post('/groups/{groupId}/settlements/confirm', [ExpenseController::class, 'confirmSettlement']);
    // O credor decide sobre o comprovante que um responsável enviou (feature 20261110-quem-paga-se-declara-e-credor-recusa).
    Route::post('/groups/{groupId}/settlements/accept', [SettlementDecisionController::class, 'accept']);
    Route::post('/groups/{groupId}/settlements/refuse', [SettlementDecisionController::class, 'refuse']);
    // Único DELETE físico da feature: o próprio comprovante, com o aval de hard delete (D7-A).
    Route::delete('/groups/{groupId}/settlements/confirmation', [SettlementDecisionController::class, 'destroy']);
    // Complemento com justificativa e foto de quem paga pelo devedor (feature 20261114-historico-de-comprovantes-e-justificativa).
    Route::post('/groups/{groupId}/settlements/complement', [SettlementDecisionController::class, 'complement']);

    Route::get('/groups/{groupId}/expenses', [ExpenseController::class, 'indexByGroup']);
    Route::get('/groups/{groupId}/expenses/monthly', [ExpenseController::class, 'getMonthlyExpenses']);
    Route::get('/groups/{groupId}/expenses/summary', [ExpenseController::class, 'summary']);
    Route::get('/groups/{groupId}/expenses/focus-cycle', [ExpenseController::class, 'focusCycle']);
    Route::post('/groups/{groupId}/expenses/close', [ExpenseController::class, 'close']);
    Route::post('/groups/{groupId}/expenses/reopen', [ExpenseController::class, 'reopen']);
    Route::get('/groups/{groupId}/expenses/cycles', [ExpenseController::class, 'cycleHistory']);
    Route::get('/groups/{groupId}/expenses/pending-cycles', [ExpenseController::class, 'pendingCycles']);
    Route::get('/groups/{groupId}/expenses/closing-report', [ExpenseController::class, 'closingReport']);

    Route::get('/groups/{groupId}/expenses/report/{year}', [GroupExpenseReportController::class, 'reportByGroupAndYear']);
    Route::get('/group/{groupId}/report-monthly/{year}', [GroupExpenseReportController::class, 'reportByGroupAndYearMonthlySettlement']);

});

// Download de comprovante de pagamento: fora de `jwt.auth` de propósito — a aba
// do browser aberta pelo link não envia `Authorization: Bearer`. Autorizado
// pela URL assinada de curta duração emitida nos accessors de `Quota` /
// `SettlementConfirmation`. Ver ADR-005.
Route::get('/groups/{groupId}/proofs/{type}/{id}', [ProofDownloadController::class, 'show'])
    ->middleware('signed')
    ->name('proofs.show');

// Foto de perfil do usuário: mesma justificativa do ADR-005 — a tag `<img>` não
// manda `Authorization: Bearer`. Autorizada pela URL assinada de curta duração
// emitida no accessor `User::avatar_url`.
Route::get('/user/{userId}/photo', [UserPhotoController::class, 'show'])
    ->middleware('signed')
    ->name('user.photo');
