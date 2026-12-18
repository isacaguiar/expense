<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso único de que a própria conta foi desativada (feature 20261116-exclusao-de-conta, R13, plan §6).
 * Só traz o primeiro nome de quem recebe: nada de terceiros, grupos ou valores. Convenção da R16: todo aviso
 * de conta passa por `User::receivesNotices()`, mas este vai para quem acabou de pedir a desativação.
 */
class AccountDeactivatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name) {}

    public function build()
    {
        return $this->subject('Sua conta foi desativada')
            ->view('email.account-deactivated')
            ->with([
                'name' => $this->name,
                'reactivateUrl' => config('services.frontend_app_url'),
            ]);
    }
}
