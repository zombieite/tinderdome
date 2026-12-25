<?php

declare(strict_types=1);

namespace YaaRegression;

use Illuminate\Support\Facades\DB;

final class EventsTest extends SiteTestCase
{
    public function test_guests_see_upcoming_events_but_can_also_open_a_past_event(): void
    {
        $this->event(['event_name' => 'Future After-Party', 'event_class' => 'neotropolis']);
        $past = $this->event(['event_name' => 'Past After-Party', 'event_date' => now()->subDays(4)->toDateString()]);
        $this->get('/')->assertOk()->assertSee('Future After-Party')->assertDontSee('Past After-Party')
            ->assertSee('/css/neotropolis.css', false);
        $this->get("/event/$past/Past-After-Party")->assertOk()->assertSee('Past After-Party')
            ->assertSee('Signups are not open')->assertDontSee('Edit event');
        $this->get('/event/2147483647/Missing')->assertNotFound();
    }

    public function test_only_site_owner_can_create_or_edit_events(): void
    {
        $owner = $this->owner();
        $member = $this->user();
        $event = $this->event();
        $fields = ['event_name' => 'Neo After-Party', 'event_class' => 'neotropolis', 'event_date' => now()->addDays(4)->toDateString()];
        $this->signIn($member)->get('/create-event')->assertForbidden();
        $this->post('/create-event', $fields)->assertForbidden();
        $this->post("/event/$event/Fixture-Mission/edit", $fields)->assertForbidden();
        $this->signIn($owner)->post('/create-event', $fields)->assertRedirect();
        $new = DB::table('event')->where('event_name', $fields['event_name'])->first();
        self::assertSame($owner->id, $new->created_by);
        $this->get("/event/$new->event_id/Neo-After-Party/edit")->assertOk()->assertSee('Neo After-Party');
        $this->post("/event/$event/Fixture-Mission/edit", $fields + ['bounty_hunt' => 'on'])
            ->assertRedirect("/event/$event/Neo-After-Party");
        $this->assertDatabaseHas('event', ['event_id' => $event, 'event_name' => 'Neo After-Party', 'bounty_hunt' => 1]);
    }

    public function test_event_page_signup_and_dropout_change_only_that_event(): void
    {
        $user = $this->user();
        $event = $this->event();
        $other = $this->event();
        $this->attend($user, $other);
        $form = ['attending_event_form' => '1', 'attending_event_id' => (string) $event];
        $this->signIn($user)->post('/', $form + ["attending_event_id_$event" => 'on'])->assertOk();
        self::assertNotNull($this->attendance($user, $event));
        $this->post('/', $form)->assertOk();
        self::assertNull($this->attendance($user, $event));
        self::assertNotNull($this->attendance($user, $other));
    }

    public function test_signup_requires_a_photo_and_a_valid_event_window(): void
    {
        $user = $this->user(['number_photos' => 0]);
        $event = $this->event();
        $past = $this->event(['event_date' => now()->subDays(4)->toDateString()]);
        $this->signIn($user)->post('/', ['attending_event_form' => '1', "attending_event_id_$event" => 'on'])->assertOk();
        self::assertNull($this->attendance($user, $event));
        $user->update(['number_photos' => 1]);
        $this->post('/', ['attending_event_form' => '1', 'attending_event_id' => $past, "attending_event_id_$past" => 'on'])->assertOk();
        self::assertNull($this->attendance($user, $past));
    }

    public function test_assignment_keeps_matching_open_below_minimum(): void
    {
        $event = $this->event();
        $unassigned = $this->user();
        $assigned = $this->user();
        $partner = $this->user();
        $this->attend($unassigned, $event);
        $this->attend($assigned, $event);
        $this->attend($partner, $event);
        $this->signIn($unassigned)->get("/match-me?event_id=$event")->assertRedirect('/');
        DB::table('attending')->where('user_id', $assigned->id)->update(['user_id_of_match' => $partner->id]);
        $this->get('/')->assertOk()->assertSee('3 signups')->assertDontSee('signups still needed');
        $this->get("/match-me?event_id=$event")->assertOk();
    }
}
