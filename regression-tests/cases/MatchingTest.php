<?php

declare(strict_types=1);

namespace YaaRegression;

use App\Util;
use Illuminate\Support\Facades\DB;

final class MatchingTest extends SiteTestCase
{
    public function test_quarry_results_use_the_selected_events_nickname_and_photo(): void
    {
        $hunter = $this->user();
        $candidate = $this->user(['name' => 'Default Candidate']);
        $event = $this->event(['event_class' => 'neotropolis', 'bounty_hunt' => 1]);
        $this->attend($hunter, $event);
        $this->attend($candidate, $event);
        $this->fillEvent($event, 18);
        $this->themedProfile($candidate, \App\Appearance::Neotropolis, ['name' => 'Neo Candidate', 'number_photos' => 1]);
        $this->signIn($hunter)->get("/hunt?event_id=$event")->assertOk()
            ->assertSee('/css/neotropolis.css', false)->assertSee('Neo Candidate')
            ->assertSee("/profile-photo/$candidate->id/neotropolis/1", false);
    }

    public function test_signup_match_block_and_replacement_end_to_end(): void
    {
        $event = $this->event();
        $alice = $this->user();
        $bob = $this->user();
        $carol = $this->user();
        $this->attend($bob, $event);
        $this->attend($carol, $event);
        $this->fillEvent($event, 17);
        $this->choice($alice, $bob, 3);
        $this->choice($bob, $carol, 3);

        $this->signIn($alice)->post('/', ['attending_event_form' => '1', "attending_event_id_$event" => 'on'])->assertOk();
        $this->post("/match-me?event_id=$event", ['matchme' => '1'])->assertRedirect("/profile/match?event_id=$event");
        self::assertSame($bob->id, $this->attendance($alice, $event)->user_id_of_match);
        self::assertSame($alice->id, $this->attendance($bob, $event)->user_id_of_match);
        $this->get("/profile/match?event_id=$event")->assertOk()->assertSee($bob->name);
        $this->post('/profile/compatible', ['chosen' => $bob->id, 'No' => '1'])->assertRedirect('/');

        self::assertNull($this->attendance($alice, $event)->user_id_of_match);
        self::assertNull($this->attendance($bob, $event)->user_id_of_match);
        self::assertSame(0, $this->attendance($alice, $event)->rematch_eligible);
        self::assertSame(1, $this->attendance($bob, $event)->rematch_eligible);
        $this->assertDatabaseHas('choose', ['chooser_id' => $alice->id, 'chosen_id' => $bob->id, 'choice' => 0]);

        $this->post('/', ['attending_event_form' => '1', 'attending_event_id' => $event])->assertOk();
        self::assertSame(0, $this->attendance($alice, $event)->rematch_eligible);
        $this->post("/match-me?event_id=$event", ['matchme' => '1'])->assertRedirect('/');

        $this->signOut();
        $this->signIn($bob)->get('/')->assertOk()
            ->assertSee('Your match is no longer available.')
            ->assertSee("/match-me?event_id=$event", false);
        $this->get("/profile/match?event_id=$event")->assertOk()->assertSee('is no longer available');
        // Preserve the existing cooldown; advance the stored attempt time, not the system clock.
        DB::table('attending')->where('user_id', $bob->id)->where('event_id', $event)
            ->update(['match_requested' => DB::raw('now() - interval 31 minute')]);
        $this->post("/match-me?event_id=$event", ['matchme' => '1'])->assertRedirect("/profile/match?event_id=$event");
        self::assertSame($carol->id, $this->attendance($bob, $event)->user_id_of_match);
        self::assertSame($bob->id, $this->attendance($carol, $event)->user_id_of_match);
        self::assertNull($this->attendance($bob, $event)->rematch_eligible);
        self::assertSame(0, $this->attendance($alice, $event)->rematch_eligible);
    }

    public function test_block_after_partner_marked_found_preserves_assignment(): void
    {
        $event = $this->event();
        $a = $this->user();
        $b = $this->user();
        $this->attend($a, $event, $b);
        $this->attend($b, $event, $a);
        $this->choice($b, $a, -1);
        $this->signIn($a)->post('/profile/compatible', ['chosen' => $b->id, 'No' => '1'])->assertRedirect('/');
        self::assertSame($a->id, $this->attendance($b, $event)->user_id_of_match);
        self::assertSame($b->id, $this->attendance($a, $event)->user_id_of_match);
        self::assertNull($this->attendance($b, $event)->rematch_eligible);
    }

    public function test_denied_attendee_is_excluded_even_if_their_rating_is_highest(): void
    {
        $event = $this->event();
        $viewer = $this->user();
        $denied = $this->user();
        $other = $this->user();
        $this->attend($viewer, $event);
        $this->attend($denied, $event, replacement: 0);
        $this->attend($other, $event);
        $this->choice($viewer, $denied, 3);
        self::assertSame([$other->id], array_column(Util::the_algorithm($viewer, $event), 'user_id'));
    }

    public function test_failed_attempt_keeps_replacement_notice(): void
    {
        $event = $this->event();
        $viewer = $this->user();
        $this->attend($viewer, $event, replacement: 1);
        $this->signIn($viewer)->post("/match-me?event_id=$event", ['matchme' => '1'])->assertOk()
            ->assertSee('We could not find you a match yet');
        self::assertSame(1, $this->attendance($viewer, $event)->rematch_eligible);
        self::assertNull($this->attendance($viewer, $event)->user_id_of_match);
    }

    public function test_hunter_can_choose_someone_who_already_has_a_quarry(): void
    {
        $event = $this->event(['bounty_hunt' => 1]);
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $this->attend($a, $event);
        $this->attend($b, $event, $c);
        $this->attend($c, $event);
        $this->signIn($a)->post("/hunt?event_id=$event", ['huntme' => '1', 'chosen_quarry_id' => $b->id])
            ->assertRedirect("/profile/match?event_id=$event");
        self::assertSame($b->id, $this->attendance($a, $event)->user_id_of_match);
        self::assertSame($c->id, $this->attendance($b, $event)->user_id_of_match);
        self::assertNull($this->attendance($c, $event)->user_id_of_match);
    }

    public function test_quarry_blocking_their_hunter_does_not_affect_their_own_hunt(): void
    {
        $event = $this->event(['bounty_hunt' => 1]);
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $d = $this->user();
        $this->attend($a, $event, $b);
        $this->attend($b, $event, $c);
        $this->attend($c, $event);
        $this->attend($d, $event);
        $this->choice($b, $a, 1);
        $this->signIn($b)->post('/profile/compatible', ['chosen' => $a->id, 'No' => '1'])->assertSuccessful();
        self::assertNull($this->attendance($a, $event)->user_id_of_match);
        self::assertSame(1, $this->attendance($a, $event)->rematch_eligible);
        self::assertSame($c->id, $this->attendance($b, $event)->user_id_of_match);
        self::assertNull($this->attendance($b, $event)->rematch_eligible);
        $this->signIn($a)->get("/profile/match?event_id=$event")->assertOk()->assertSee('is no longer available')
            ->assertSee('Choose a new quarry');
        $this->post("/hunt?event_id=$event", ['huntme' => '1', 'chosen_quarry_id' => $d->id])
            ->assertRedirect("/profile/match?event_id=$event");
        self::assertSame($d->id, $this->attendance($a, $event)->user_id_of_match);
        self::assertNull($this->attendance($a, $event)->rematch_eligible);
    }

    public function test_blocking_own_quarry_denies_replacement_but_does_not_release_incoming_hunt(): void
    {
        $event = $this->event(['bounty_hunt' => 1]);
        $a = $this->user();
        $b = $this->user();
        $c = $this->user();
        $d = $this->user();
        $this->attend($a, $event, $b);
        $this->attend($b, $event);
        $this->attend($c, $event, $a);
        $this->attend($d, $event);
        $this->signIn($a)->post('/profile/compatible', ['chosen' => $b->id, 'No' => '1'])->assertSuccessful();
        self::assertNull($this->attendance($a, $event)->user_id_of_match);
        self::assertSame(0, $this->attendance($a, $event)->rematch_eligible);
        self::assertSame($a->id, $this->attendance($c, $event)->user_id_of_match);
        $this->post("/hunt?event_id=$event", ['huntme' => '1', 'chosen_quarry_id' => $d->id])->assertRedirect('/');
        $this->signIn($d);
        // An attendee who forfeited their hunt can still be a quarry once not already claimed.
        DB::table('attending')->where('user_id', $c->id)->update(['user_id_of_match' => null]);
        self::assertContains($a->id, array_column(Util::the_algorithm($d, $event), 'user_id'));
    }
}
