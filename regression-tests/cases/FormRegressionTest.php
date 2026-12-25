<?php

declare(strict_types=1);

namespace YaaRegression;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;

final class FormRegressionTest extends SiteTestCase
{
    public static function eventNames(): array
    {
        return [
            'fragment' => ['Camp #2', 'Camp-2'],
            'path and query' => ['Camp A/B? 50% off', 'Camp-A-B-50-off'],
            'no usable characters' => ['#?', 'event'],
        ];
    }

    #[DataProvider('eventNames')]
    public function test_new_event_with_punctuation_can_be_opened_and_edited(string $name, string $slug): void
    {
        $owner = $this->owner();
        $response = $this->signIn($owner)->post('/create-event', [
            'event_name' => $name, 'event_class' => 'wasteland', 'event_date' => now()->addDay()->toDateString(),
        ])->assertRedirect();
        $location = $response->headers->get('Location');
        self::assertStringEndsWith('/'.$slug, $location);
        $page = $this->get($location);
        $page->assertOk()->assertSee($name);
        $html = new DOMDocument();
        $html->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $link = (new DOMXPath($html))->evaluate('string(//a[normalize-space(.) = "Edit event"]/@href)');
        self::assertNotSame('', $link);
        $this->get($link)->assertOk()->assertViewIs('create_event')->assertSee($name);
        $path = parse_url($location, PHP_URL_PATH);
        $this->get('/')->assertOk()->assertSee('href="'.$path.'"', false);
        $this->signOut();
        $this->get('/')->assertOk()->assertSee('href="'.$path.'"', false);
    }

    public function test_registration_accepts_omitting_optional_profile_fields(): void
    {
        $this->post('/register', [
            'name' => 'New Account', 'email' => 'optional@example.invalid',
            'password' => 'fixture-password', 'password_confirmation' => 'fixture-password',
            'signup_code' => 'fixture-signup-code',
        ])->assertRedirect('/image/upload?new_user=1');
        $this->assertDatabaseHas('users', ['email' => 'optional@example.invalid', 'description' => '', 'video_id' => '']);
    }
}
