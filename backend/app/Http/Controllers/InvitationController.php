<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InvitationController extends Controller
{
    // Verifica e ativa
    public function verify(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:ex_users,email',
            'token' => 'required|string',
            'password' => 'required|string|min:6|confirmed', // campo "password_confirmation" também obrigatório
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json(['message' => 'Usuário não encontrado.'], 404);
        }

        $resetTokenFromCache = Cache::get('password-reset-token:'.$user->email);
        $isResetTokenValid = $resetTokenFromCache && $resetTokenFromCache === $request->token;

        $invitationTokenFromCache = Cache::get('invitation-token:'.$user->email);
        $isInvitationTokenValid = $invitationTokenFromCache && $invitationTokenFromCache === $request->token;

        if (! $isInvitationTokenValid && ! $isResetTokenValid) {
            return response()->json(['message' => 'Token inválido ou expirado.'], 401);
        }

        // Conta desativada (feature 20261116-exclusao-de-conta): só o token de RECUPERAÇÃO reativa. O de convite
        // define a senha e a conta continua desativada.
        $reactivating = $isResetTokenValid && $user->isDeactivated();

        // Atualiza senha final e confirma e-mail
        $user->password = Hash::make($request->password);
        $user->email_verified_at = $user->email_verified_at ?? now();
        $user->save();

        if ($reactivating) {
            app(AccountLifecycleService::class)->reactivate($user);
        }

        // Limpa o token usado (uso único)
        if ($isResetTokenValid) {
            Cache::forget('password-reset-token:'.$user->email);
        }
        if ($isInvitationTokenValid) {
            Cache::forget('invitation-token:'.$user->email);
        }

        // Envia e-mail de confirmação
        Mail::send('email.activation-confirmation', [
            'user' => $user,
        ], function ($mail) use ($user) {
            $mail->to($user->email)->subject('Conta ativada com sucesso');
        });

        return response()->json([
            'message' => $reactivating ? 'Conta reativada e senha definida.' : 'Senha definida com sucesso.',
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:ex_users,email',
        ]);

        $user = User::where('email', $request->email)->first();

        // Limitar múltiplas requisições (ex: 1 por 15 min)
        $cacheKeyRateLimit = 'password-reset-rate:'.$user->email;
        if (Cache::has($cacheKeyRateLimit)) {
            return response()->json([
                'message' => 'Você já solicitou recuperação recentemente. Aguarde alguns minutos.',
            ], 429); // Too Many Requests
        }

        // Gerar token (guardado só no Cache — a senha atual do usuário não é tocada aqui,
        // só é trocada de fato em verify() depois que o token é confirmado)
        $token = bin2hex(random_bytes(16));
        $cacheKeyToken = 'password-reset-token:'.$user->email;
        Cache::put($cacheKeyToken, $token, now()->addMinutes(60));

        $resetLink = config('services.frontend_app_url').'/recuperar-senha?'.http_build_query(['email' => $user->email, 'token' => $token]);

        try {
            Mail::send('email.password-reset', [
                'user' => $user,
                'resetLink' => $resetLink,
            ], function ($mail) use ($user) {
                $mail->to($user->email)
                    ->subject('Recuperação de senha - Shared Expense');
            });
        } catch (\Throwable $e) {
            Log::error('Falha ao enviar e-mail de recuperação de senha', [
                'user_id' => $user->id,
                'exception' => $e::class,
            ]);

            return response()->json([
                'message' => 'Não foi possível enviar o e-mail de recuperação agora. Tente novamente em instantes.',
            ], 500);
        }

        // Só bloqueia novas tentativas depois que o e-mail foi enviado com sucesso
        Cache::put($cacheKeyRateLimit, true, now()->addMinutes(15));

        return response()->json(['message' => 'Link de recuperação enviado para seu e-mail.']);
    }
}
