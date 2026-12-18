<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso único de que a própria conta foi excluída (feature 20261116-exclusao-de-conta, R13, plan §6).
 * O nome e o e-mail do destinatário são capturados **antes** da anonimização e passados para cá. Nada de
 * terceiros, grupos ou valores.
 */
class AccountDeletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name) {}

    public function build()
    {
        return $this->subject('Sua conta foi excluída')
            ->view('email.account-deleted')
            ->with(['name' => $this->name]);
    }
}
