<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\ContactPrivacy;
use PHPUnit\Framework\TestCase;

/**
 * A regra da opção "mostrar meu Pix e WhatsApp aos membros dos meus grupos" (feature
 * 20261212-privacidade-do-pix-e-whatsapp-aos-membros, TASK-791), toda em memória: sem banco, sem requisição.
 * Quem pede a resposta é o espectador; o dono do dado sempre vê o próprio (R6).
 */
class ContactPrivacyTest extends TestCase
{
    private const OWNER_ID = 10;

    private const OTHER_ID = 20;

    private function owner(bool $shares, ?string $pix = 'bruno@example.test', ?string $whatsapp = '(71) 91234-5678'): User
    {
        $user = new User;
        $user->id = self::OWNER_ID;
        $user->name = 'Bruno';
        $user->email = 'bruno@example.test';
        $user->pix = $pix;
        $user->whatsapp = $whatsapp;
        $user->share_contact = $shares;

        return $user;
    }

    public function test_the_contact_columns_are_pix_and_whatsapp(): void
    {
        $this->assertSame(['pix', 'whatsapp'], ContactPrivacy::CONTACT);
    }

    public function test_the_columns_members_already_see_never_include_the_contact(): void
    {
        $this->assertSame([], array_intersect(ContactPrivacy::CONTACT, ContactPrivacy::VISIBLE_TO_MEMBERS));
        $this->assertNotContains('share_contact', ContactPrivacy::VISIBLE_TO_MEMBERS);
    }

    public function test_it_is_visible_to_anyone_when_the_owner_shares(): void
    {
        $owner = $this->owner(true);

        $this->assertTrue(ContactPrivacy::visibleTo($owner, self::OTHER_ID));
        $this->assertTrue(ContactPrivacy::visibleTo($owner, self::OWNER_ID));
        $this->assertTrue(ContactPrivacy::visibleTo($owner, null));
    }

    public function test_it_is_hidden_from_other_people_and_from_nobody_when_the_owner_does_not_share(): void
    {
        $owner = $this->owner(false);

        $this->assertFalse(ContactPrivacy::visibleTo($owner, self::OTHER_ID));
        $this->assertFalse(ContactPrivacy::visibleTo($owner, null));
    }

    public function test_the_owner_always_sees_their_own_contact(): void
    {
        $this->assertTrue(ContactPrivacy::visibleTo($this->owner(false), self::OWNER_ID));
    }

    public function test_an_owner_without_an_id_is_not_taken_for_a_viewer_without_an_id(): void
    {
        $owner = $this->owner(false);
        $owner->id = null;

        $this->assertFalse(ContactPrivacy::visibleTo($owner, null));
    }

    public function test_a_model_loaded_without_the_option_hides_the_contact_from_others(): void
    {
        $partial = new User;
        $partial->setRawAttributes(['id' => self::OWNER_ID, 'name' => 'Bruno', 'pix' => 'chave', 'whatsapp' => '(71) 91234-5678']);

        $this->assertFalse(ContactPrivacy::visibleTo($partial, self::OTHER_ID));
        $this->assertTrue(ContactPrivacy::visibleTo($partial, self::OWNER_ID));
    }

    public function test_hide_from_takes_pix_and_whatsapp_out_of_the_json_and_keeps_the_rest(): void
    {
        $owner = $this->owner(false);

        ContactPrivacy::hideFrom($owner, self::OTHER_ID);
        $json = $owner->toArray();

        $this->assertArrayNotHasKey('pix', $json);
        $this->assertArrayNotHasKey('whatsapp', $json);
        $this->assertSame('Bruno', $json['name']);
        $this->assertSame('bruno@example.test', $json['email']);
        $this->assertSame(self::OWNER_ID, $json['id']);
    }

    public function test_hide_from_leaves_the_model_values_readable_for_the_has_pix_flag(): void
    {
        $owner = $this->owner(false);

        ContactPrivacy::hideFrom($owner, self::OTHER_ID);

        $this->assertSame('bruno@example.test', $owner->pix);
        $this->assertSame('(71) 91234-5678', $owner->whatsapp);
    }

    public function test_hide_from_does_nothing_when_the_owner_shares(): void
    {
        $owner = $this->owner(true);

        ContactPrivacy::hideFrom($owner, self::OTHER_ID);
        $json = $owner->toArray();

        $this->assertSame('bruno@example.test', $json['pix']);
        $this->assertSame('(71) 91234-5678', $json['whatsapp']);
    }

    public function test_hide_from_does_nothing_when_the_viewer_is_the_owner(): void
    {
        $owner = $this->owner(false);

        ContactPrivacy::hideFrom($owner, self::OWNER_ID);
        $json = $owner->toArray();

        $this->assertSame('bruno@example.test', $json['pix']);
        $this->assertSame('(71) 91234-5678', $json['whatsapp']);
    }

    public function test_pix_returns_the_key_or_null_by_the_same_rule(): void
    {
        $this->assertSame('bruno@example.test', ContactPrivacy::pix($this->owner(true), self::OTHER_ID));
        $this->assertNull(ContactPrivacy::pix($this->owner(false), self::OTHER_ID));
        $this->assertNull(ContactPrivacy::pix($this->owner(false), null));
        $this->assertSame('bruno@example.test', ContactPrivacy::pix($this->owner(false), self::OWNER_ID));
    }

    public function test_pix_of_someone_without_a_key_is_null_even_when_visible(): void
    {
        $this->assertNull(ContactPrivacy::pix($this->owner(true, null), self::OTHER_ID));
    }
}
