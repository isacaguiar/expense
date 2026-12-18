<?php

namespace Tests\Feature;

use App\Mail\AccountDeactivatedMail;
use App\Mail\AccountDeletedMail;
use Tests\TestCase;

/**
 * TASK-883 (feature 20261116-exclusao-de-conta, plan §6): os dois e-mails únicos de aviso.
 */
class AccountNoticeMailTest extends TestCase
{
    public function test_deactivated_mail_says_what_happened_how_to_reactivate_and_what_to_do_if_it_was_not_them(): void
    {
        config(['services.frontend_app_url' => 'http://localhost:3000/app']);

        $mail = new AccountDeactivatedMail('Ana');
        $html = $mail->render();

        $this->assertSame('Sua conta foi desativada', $mail->build()->subject);
        $this->assertStringContainsString('Ana', $html);
        $this->assertStringContainsString('desativada', $html);
        $this->assertStringContainsString('Esqueci minha senha', $html);
        $this->assertStringContainsString('http://localhost:3000/app', $html);
        $this->assertStringContainsString('Se não foi você', $html);
        $this->assertStringContainsString('<img', $html);
    }

    public function test_deleted_mail_says_what_happened_and_what_to_do_but_offers_no_reactivation(): void
    {
        $mail = new AccountDeletedMail('Ana');
        $html = $mail->render();

        $this->assertSame('Sua conta foi excluída', $mail->build()->subject);
        $this->assertStringContainsString('Ana', $html);
        $this->assertStringContainsString('excluída', $html);
        $this->assertStringContainsString('Se não foi você', $html);
        $this->assertStringNotContainsString('Esqueci minha senha', $html);
        $this->assertStringContainsString('<img', $html);
    }

    public function test_neither_mail_carries_third_party_names_groups_or_amounts(): void
    {
        foreach ([new AccountDeactivatedMail('Ana'), new AccountDeletedMail('Ana')] as $mail) {
            $html = $mail->render();

            $this->assertStringNotContainsString('R$', $html);
            $this->assertStringNotContainsString('grupo', mb_strtolower(strip_tags($html)));
            $this->assertStringNotContainsString('Novemax', $html);
        }
    }
}
