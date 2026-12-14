<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ContactPrivacy;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Guarda do R8 (feature 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-792): uma coluna nova em `ex_users`
 * não pode vazar para os membros por esquecimento. As rotas de membros e de despesa devolvem o `User` inteiro, então
 * toda coluna precisa estar numa de três listas, e quem cria a coluna é obrigado a decidir em qual:
 *
 *  - `User::$hidden`: nunca sai em JSON;
 *  - `ContactPrivacy::CONTACT`: sai só quando a pessoa deixa (`share_contact`) ou para ela mesma;
 *  - `ContactPrivacy::VISIBLE_TO_MEMBERS`: os membros já a recebem hoje, sem depender da opção.
 */
class ContactPrivacyColumnsTest extends TestCase
{
    /**
     * As colunas de `$columns` que nenhuma das três listas nomeia.
     *
     * @param  array<int, string>  $columns
     * @return array<int, string>
     */
    private function unclassified(array $columns): array
    {
        $known = array_merge((new User)->getHidden(), ContactPrivacy::CONTACT, ContactPrivacy::VISIBLE_TO_MEMBERS);

        return array_values(array_diff($columns, $known));
    }

    /**
     * As colunas nomeadas em mais de uma das três listas.
     *
     * @return array<int, string>
     */
    private function listedTwice(): array
    {
        $lists = [
            array_unique((new User)->getHidden()),
            array_unique(ContactPrivacy::CONTACT),
            array_unique(ContactPrivacy::VISIBLE_TO_MEMBERS),
        ];

        $count = [];
        foreach ($lists as $names) {
            foreach ($names as $name) {
                $count[$name] = ($count[$name] ?? 0) + 1;
            }
        }

        return array_keys(array_filter($count, fn (int $times) => $times > 1));
    }

    public function test_every_column_of_ex_users_is_classified(): void
    {
        $missing = $this->unclassified(Schema::getColumnListing('ex_users'));

        $this->assertSame(
            [],
            $missing,
            'Coluna(s) de ex_users sem classificação: '.implode(', ', $missing).'. Coloque cada uma em User::$hidden '
            .'(nunca sai), ContactPrivacy::CONTACT (governada pela opção) ou ContactPrivacy::VISIBLE_TO_MEMBERS '
            .'(os membros já a veem hoje).'
        );
    }

    public function test_the_three_lists_do_not_overlap(): void
    {
        $twice = $this->listedTwice();

        $this->assertSame([], $twice, 'Coluna(s) em mais de uma lista: '.implode(', ', $twice).'.');
    }

    public function test_a_column_nobody_classified_is_pointed_out(): void
    {
        $columns = array_merge(Schema::getColumnListing('ex_users'), ['tax_id']);

        $this->assertSame(['tax_id'], $this->unclassified($columns));
    }
}
