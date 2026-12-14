<?php

namespace App\Http\Controllers;

use App\Support\AvatarStorage;
use App\Support\PixKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    /**
     * Atualiza a chave Pix do usuário autenticado. A chave só é aceita na forma limpa (CPF e CNPJ só dígitos, celular
     * `+55…`, e-mail e chave aleatória em minúsculas) e é gravada normalizada. Gravar por aqui é um ato explícito:
     * valida sempre, mesmo repetindo uma chave antiga inválida.
     */
    public function atualizarPix(Request $request)
    {
        $this->normalizePixInput($request);

        $validator = Validator::make($request->all(), [
            'pix' => ['required', 'string', 'max:100', $this->pixKeyRule(null)],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user(); // Recupera o usuário autenticado

        $user->pix = $request->input('pix');
        $user->save();

        return response()->json([
            'message' => 'Chave Pix atualizada com sucesso.',
            'pix' => $user->pix,
        ]);
    }

    /**
     * Atualiza os dados de perfil (nome, e-mail, pix, whatsapp e a opção de mostrar o contato aos membros dos grupos,
     * `share_contact`) do usuário autenticado. A chave Pix só é validada
     * quando mudou em relação à gravada: o perfil reenvia a chave inteira, e quem tem uma chave antiga inválida
     * precisa poder trocar só o nome (a correção da chave é pressionada pelo aviso do topo).
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $this->normalizePixInput($request);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:ex_users,email,'.$user->id,
            'pix' => ['nullable', 'string', 'max:100', $this->pixKeyRule(PixKey::normalize($user->pix))],
            'whatsapp' => 'nullable|string|regex:/^\(\d{2}\) 9\d{4}-\d{4}$/',
            'notify_whatsapp' => 'boolean',
            'share_contact' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user->name = $request->name;
        $user->email = $request->email;
        $user->pix = $request->input('pix');
        $user->whatsapp = $request->whatsapp;
        $user->notify_whatsapp = $request->boolean('notify_whatsapp');
        // Ao contrário de `notify_whatsapp` (que vira falso quando falta), a ausência de `share_contact` MANTÉM a escolha
        // gravada: um bundle web em cache, que ainda não conhece o campo, não pode religar o compartilhamento de quem o
        // desligou (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, R4).
        if ($request->has('share_contact')) {
            $user->share_contact = $request->boolean('share_contact');
        }
        $user->save();

        return response()->json([
            'message' => 'Perfil atualizado com sucesso.',
            'name' => $user->name,
            'email' => $user->email,
            'pix' => $user->pix,
            // O aviso do topo some ao salvar o perfil, sem nova chamada a `/api/me`. Quem trocou só o nome e mantém
            // uma chave antiga inválida segue `invalid` (a P2 deixa salvar, mas não finge que a chave está certa).
            'pix_status' => PixKey::status($user->pix),
            'whatsapp' => $user->whatsapp,
            'notify_whatsapp' => $user->notify_whatsapp,
            // Explícito porque a coluna está em `User::$hidden`: o perfil mostra de volta a escolha que a pessoa fez.
            'share_contact' => $user->share_contact,
        ]);
    }

    /**
     * Troca o `pix` do pedido pela forma normalizada (`PixKey::normalize`) antes da validação, para o que é validado
     * ser o mesmo que é gravado. Um valor que não é texto (array, por exemplo) fica como veio: a regra `string`
     * devolve o `422`, em vez de um `TypeError` (500) ao normalizar.
     */
    private function normalizePixInput(Request $request): void
    {
        $pix = $request->input('pix');

        if ($pix === null || is_string($pix)) {
            $request->merge(['pix' => PixKey::normalize($pix)]);
        }
    }

    /**
     * Regra de validação da chave Pix. `$unchangedValue` é a chave hoje gravada, já normalizada: se o valor enviado
     * é igual a ela, não é revalidado. `null` (nenhuma chave gravada, ou a rota que sempre valida) revalida sempre,
     * porque um valor enviado nunca é `null` quando a regra roda.
     */
    private function pixKeyRule(?string $unchangedValue): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($unchangedValue): void {
            // Fora de texto, quem reclama é a regra `string`; o Laravel segue para as regras seguintes mesmo assim.
            if (! is_string($value) || $value === $unchangedValue) {
                return;
            }

            if (! PixKey::isValid($value)) {
                $fail('A chave Pix não é válida. Informe um CPF, CNPJ, celular (+55…), e-mail ou chave aleatória.');
            }
        };
    }

    /**
     * Envia (ou substitui) a foto de perfil do usuário autenticado. Grava no
     * disco privado via `AvatarStorage` e responde com `avatar_url` já
     * resolvido (foto enviada > Google > null).
     */
    public function uploadPhoto(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'foto' => 'required|'.AvatarStorage::UPLOAD_RULE,
        ], AvatarStorage::UPLOAD_MESSAGES);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();

        // Grava a nova, salva o `photo_path` e só então apaga a antiga (TASK-674, D2-A): se a gravação falhar
        // (`store` aborta), o usuário não perde a foto que já tinha.
        $oldPath = $user->photo_path;
        $user->photo_path = AvatarStorage::store($request->file('foto'), $user->id);
        $user->save();
        AvatarStorage::delete($oldPath);

        return response()->json(['avatar_url' => $user->avatar_url]);
    }

    /**
     * Remove a foto de perfil enviada pelo usuário autenticado. `avatar_url`
     * volta a apontar para a foto do Google, se houver, ou `null`.
     */
    public function deletePhoto(Request $request)
    {
        $user = $request->user();

        AvatarStorage::delete($user->photo_path);
        $user->photo_path = null;
        $user->save();

        return response()->json(['avatar_url' => $user->avatar_url]);
    }

    /**
     * Troca a senha do usuário autenticado
     */
    public function changePassword(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        if ($user->password === null) {
            return response()->json([
                'errors' => ['current_password' => ['Esta conta não tem senha local definida.']],
            ], 422);
        }

        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'errors' => ['current_password' => ['Senha atual incorreta.']],
            ], 422);
        }

        $user->password = $request->new_password;
        $user->save();

        return response()->json(['message' => 'Senha atualizada com sucesso.']);
    }
}
