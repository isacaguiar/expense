<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PixKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        return response()->json([
            'message' => 'Este endpoint foi descontinuado. Use /api/pre-register.',
        ], 410);
    }

    public function login(Request $request)
    {
        Log::info('Tentativa de login recebida', [
            'email' => $request->email,
        ]);

        $credentials = $request->only('email', 'password');

        /*if (!$token = auth()->attempt($credentials)) {
            Log::warning('Falha no login: credenciais inválidas', ['email' => $credentials['email'] ?? null]);
            return response()->json(['error' => 'Não autorizado'], 401);
        }*/
        // Conta criada pelo Google nasce sem senha (`password` nulo). `attempt()` chamaria `Hash::check($senha, null)`,
        // que lança RuntimeException e viraria 500 (e denunciaria que o e-mail é de uma conta do Google). Responde o
        // mesmo 401 e a mesma mensagem de credenciais inválidas (BL-134).
        $email = $credentials['email'] ?? null;
        if (is_string($email) && User::where('email', $email)->whereNull('password')->exists()) {
            Log::warning('Falha no login: credenciais inválidas', ['email' => $email]);

            return response()->json(['error' => 'Não autorizado'], 401);
        }

        if (! $token = Auth::guard('api')->attempt($credentials)) {
            Log::warning('Falha no login: credenciais inválidas', ['email' => $credentials['email'] ?? null]);

            return response()->json(['error' => 'Não autorizado'], 401);
        }

        if (Auth::guard('api')->user()->email_verified_at === null) {
            Log::warning('Falha no login: e-mail não verificado', ['email' => $credentials['email'] ?? null]);
            Auth::guard('api')->logout();

            return response()->json([
                'error' => 'E-mail não verificado. Use "Esqueci minha senha" para confirmar seu e-mail e definir uma nova senha.',
            ], 403);
        }

        // Conta desativada (feature 20261116-exclusao-de-conta): só chega aqui quem acertou a senha, então a
        // mensagem não revela nada a quem não a sabe (senha errada já saiu em 401). O token recém-emitido é
        // invalidado e o log leva só o id (sem e-mail).
        if (Auth::guard('api')->user()->isDeactivated()) {
            Log::warning('Falha no login: conta desativada', ['user_id' => Auth::guard('api')->user()->id]);
            Auth::guard('api')->logout();

            return response()->json([
                'error' => 'Conta desativada. Use "Esqueci minha senha" para reativá-la e definir uma nova senha.',
            ], 403);
        }

        Log::info('Login bem-sucedido para o usuário', [
            'user_id' => Auth::guard('api')->user()->id,
            'email' => Auth::guard('api')->user()->email,
        ]);

        return $this->respondWithToken($token);
    }

    public function me()
    {
        $user = auth('api')->user();

        return response()->json(array_merge(
            $user->toArray(),
            [
                'max_groups_per_user' => GroupController::MAX_GROUPS_CREATED_PER_USER,
                // `none`, `ok` ou `invalid`, calculado a cada chamada (sem coluna nem cache): alimenta o aviso do topo.
                'pix_status' => PixKey::status($user->pix),
                // A escolha de mostrar o Pix e o WhatsApp aos membros dos grupos. Explícito porque a coluna está em
                // `User::$hidden` (não pode sair na lista de membros), mas quem a fez precisa vê-la de volta no perfil
                // (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros).
                'share_contact' => $user->share_contact,
                // Se a conta tem senha (as criadas pelo Google nascem sem): o diálogo de desativar/excluir escolhe por ele
                // entre pedir a senha ou o e-mail. `password` está em `User::$hidden`, então não sai por `toArray()`.
                'has_password' => $user->password !== null,
            ],
        ));
    }

    protected function respondWithToken($token)
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
        ]);
    }

    public function logout()
    {
        Log::info('Logout do usuário', [
            'user_id' => auth()->user()->id,
            'email' => auth()->user()->email,
        ]);
        auth()->logout();

        return response()->json(['message' => 'Logout realizado com sucesso.']);
    }
}
