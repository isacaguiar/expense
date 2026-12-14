<?php

namespace App\Support;

use App\Models\User;

/**
 * A regra da opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" (`ex_users.share_contact`), num lugar só.
 *
 * Com Sim (o padrão), Pix e WhatsApp saem como sempre. Com Não, saem de toda resposta que chega a outra pessoa; a
 * própria pessoa sempre vê o que é seu. O e-mail e a foto não entram nesta opção.
 *
 * Duas formas de aplicar, conforme a rota monta a resposta:
 *  - `hideFrom` para quem serializa o modelo `User` inteiro: tira `pix` e `whatsapp` do JSON (o valor segue lido no
 *    modelo, então o `has_pix` se calcula do que está gravado);
 *  - `pix` para quem monta o array à mão: devolve a chave ou `null`.
 *
 * Estática e sem estado, como `PixKey`: não consulta banco. Feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros,
 * TASK-791.
 */
class ContactPrivacy
{
    /** As colunas que a opção governa. */
    public const CONTACT = ['pix', 'whatsapp'];

    /**
     * As colunas de `ex_users` que os membros de um grupo já recebem hoje no JSON do `User`, independentemente da
     * opção. Existe para o teste que classifica toda coluna (`ContactPrivacyColumnsTest`): uma coluna nova que não
     * esteja aqui, em `CONTACT` nem em `User::$hidden` derruba o teste, e quem a cria é obrigado a decidir.
     */
    public const VISIBLE_TO_MEMBERS = [
        'id',
        'name',
        'email',
        'email_verified_at',
        'role',
        'invited_by',
        'notify_whatsapp',
        'avatar_url',
        'created_at',
        'updated_at',
    ];

    /**
     * Se o Pix e o WhatsApp de `$owner` podem aparecer para `$viewerId` (o id de quem pediu a resposta, ou `null`).
     *
     * Fecha para o lado seguro: um modelo carregado sem a coluna (um `select` parcial) tem a opção nula e conta como
     * Não, em vez de abrir o contato por acidente.
     */
    public static function visibleTo(User $owner, ?int $viewerId): bool
    {
        if ($owner->share_contact) {
            return true;
        }

        return $viewerId !== null && $owner->id === $viewerId;
    }

    /** Tira `pix` e `whatsapp` do JSON de `$owner` quando `$viewerId` não pode vê-los. O valor no modelo não muda. */
    public static function hideFrom(User $owner, ?int $viewerId): void
    {
        if (! self::visibleTo($owner, $viewerId)) {
            $owner->makeHidden(self::CONTACT);
        }
    }

    /** A chave Pix de `$owner` para `$viewerId`, ou `null` se ela não existe ou não pode ser vista. */
    public static function pix(User $owner, ?int $viewerId): ?string
    {
        return self::visibleTo($owner, $viewerId) ? $owner->pix : null;
    }
}
