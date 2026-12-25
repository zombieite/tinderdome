<?php

declare(strict_types=1);

namespace YaaRegression;

use PHPUnit\Framework\Attributes\Group;
use DOMDocument;
use DOMXPath;

#[Group('known-bug')]
final class KnownBugsTest extends SiteTestCase
{
    public function test_new_event_with_hash_in_its_name_can_be_opened_and_edited(): void
    {
        $owner = $this->owner();
        $response = $this->signIn($owner)->post('/create-event', [
            'event_name' => 'Camp #2', 'event_class' => 'wasteland', 'event_date' => now()->addDay()->toDateString(),
        ])->assertRedirect();
        $page = $this->get($response->headers->get('Location'));
        $page->assertOk()->assertSee('Camp #2');
        $html = new DOMDocument();
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $link = (new DOMXPath($html))->evaluate('string(//a[normalize-space(.) = "Edit event"]/@href)');
        self::assertNotSame('', $link);
        $this->get($link)->assertOk()->assertViewIs('create_event')->assertSee('Camp #2');
    }

    public function test_registration_accepts_omitting_optional_profile_fields(): void
    {
        $this->post('/register', [
            'name' => 'New Account', 'email' => 'optional@example.invalid',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
            'signup_code' => 'fixture-signup-code',
        ])->assertRedirect('/image/upload?new_user=1');
        $this->assertDatabaseHas('users', ['email' => 'optional@example.invalid']);
    }
}
