<?php

declare(strict_types=1);

namespace YaaRegression;

use App\Appearance;
use App\Util;
use Illuminate\Support\Facades\DB;

final class ProfilesTest extends SiteTestCase
{
    public function test_only_public_example_and_ranked_primary_photo_are_public(): void
    {
        $owner = $this->owner();
        $member = $this->user(['number_photos' => 2]);
        $this->event(['event_class' => 'neotropolis']);
        $this->themedProfile($owner, Appearance::Neotropolis, ['name' => 'Public Neo Firebird', 'number_photos' => 1]);
        $this->themedProfile($member, Appearance::Neotropolis, ['number_photos' => 1]);
        $this->photo($owner, Appearance::Neotropolis);
        $first = $this->photo($member);
        $this->photo($member, slot: 2);
        $this->photo($member, Appearance::Neotropolis);
        $this->get('/profile/Firebird')->assertOk()->assertSee('Public Neo Firebird');
        $this->get('/profile-photo/1/neotropolis/1')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/profile/$member->id")->assertRedirect('/login');
        $this->get("/profile-photo/$member->id/1")->assertNotFound();
        $this->get("/profile-photo/$member->id/neotropolis/1")->assertNotFound();
        $this->get("/profile-photo/$member->id/2")->assertNotFound();
        $rank = $this->get('/leaderboard-photo/1')->assertOk();
        self::assertSame($first, $rank->baseResponse->getFile()->getPathname());
        $this->get('/leaderboard-photo/11')->assertNotFound();
    }

    public function test_photo_requirement_blocks_other_profiles_but_not_your_own(): void
    {
        $member = $this->user();
        $this->photo($member);
        $viewer = $this->user(['number_photos' => 0]);
        $this->signIn($viewer)->get("/profile/$member->id")->assertRedirect('/image/upload');
        $this->get("/profile-photo/$member->id/1")->assertNotFound();
        $this->get("/profile/$viewer->id")->assertOk();
    }

    public function test_a_block_hides_profile_and_both_photo_sets(): void
    {
        $viewer = $this->user();
        $author = $this->user();
        $this->themedProfile($author, Appearance::Neotropolis, ['number_photos' => 1]);
        $this->photo($author);
        $this->photo($author, Appearance::Neotropolis);
        $this->choice($author, $viewer, 0);
        $this->signIn($viewer)->get("/profile/$author->id")->assertNotFound();
        $this->get("/profile-photo/$author->id/1")->assertNotFound();
        $this->get("/profile-photo/$author->id/neotropolis/1")->assertNotFound();
    }

    public function test_viewer_signup_wins_over_earlier_unjoined_event_and_no_events_falls_back_to_corporate(): void
    {
        $viewer = $this->user();
        $this->get('/')->assertOk()->assertSee('/css/corporate.css', false);
        $this->event(['event_date' => now()->addDay()->toDateString()]);
        $neo = $this->event(['event_class' => 'neotropolis']);
        $this->attend($viewer, $neo);
        $this->signIn($viewer)->get('/')->assertOk()->assertSee('/css/neotropolis.css', false);
    }

    public function test_direct_match_profile_uses_event_theme_and_default_profile_toggle_keeps_it(): void
    {
        $viewer = $this->user(['name' => 'Default Viewer']);
        $target = $this->user(['name' => 'Default Target', 'description' => 'Default biography']);
        $earlier = $this->event(['event_date' => now()->addDay()->toDateString()]);
        $neo = $this->event(['event_class' => 'neotropolis']);
        $this->attend($viewer, $earlier);
        $this->attend($viewer, $neo, $target);
        $this->attend($target, $neo, $viewer);
        $this->themedProfile($viewer, Appearance::Neotropolis, ['name' => 'Neo Viewer']);
        $this->themedProfile($target, Appearance::Neotropolis, ['name' => 'Neo Target', 'description' => '', 'number_photos' => 0]);
        $this->signIn($viewer)->get("/profile/$target->id")->assertOk()
            ->assertSee('/css/neotropolis.css', false)->assertSee('Neo Viewer')->assertSee('Neo Target')
            ->assertDontSee('Default biography')->assertSee("/profile-photo/$target->id/1", false)
            ->assertSee("Show this person's default profile", false);
        $this->get("/profile/match?event_id=$neo&default_profile=1")->assertOk()
            ->assertSee('/css/neotropolis.css', false)->assertSee('Default biography')->assertSee('Default Target')
            ->assertDontSee("Show this person's default profile", false);
    }

    public function test_themed_editor_validates_and_updates_only_the_selected_profile(): void
    {
        $user = $this->user(['name' => 'Default Identity', 'profile_vetted' => 1, 'updated_at' => '2020-01-01 00:00:00']);
        $this->signIn($user)->get('/profile/edit/neotropolis')->assertOk()->assertSee('Default Identity');
        $this->post('/profile/edit/neotropolis', ['name' => 'Firebird'])->assertSessionHasErrors('name');
        $this->post('/profile/edit/unknown', ['name' => 'Unknown'])->assertNotFound();
        $this->post('/profile/edit/neotropolis', ['name' => 'Neo Identity', 'description' => 'Neo biography'])
            ->assertRedirect('/profile/edit/neotropolis');
        $this->assertDatabaseHas('event_profiles', [
            'user_id' => $user->id, 'event_class' => 'neotropolis', 'name' => 'Neo Identity', 'description' => 'Neo biography',
        ]);
        self::assertSame('Default Identity', $user->fresh()->name);
        self::assertNull($user->fresh()->profile_vetted);
        self::assertGreaterThan('2020-01-01 00:00:00', (string) $user->fresh()->updated_at);
        $this->get('/profile/edit')->assertOk()->assertSee('Edit Neotropolis profile');
    }

    public function test_search_uses_page_theme_and_keeps_default_photo_fallback(): void
    {
        $viewer = $this->user();
        $target = $this->user(['name' => 'Default Name']);
        $event = $this->event(['event_class' => 'neotropolis']);
        $this->attend($viewer, $event);
        $this->choice($viewer, $target, 1);
        $this->themedProfile($target, Appearance::Neotropolis, ['name' => 'Neo Search Result']);
        $this->signIn($viewer)->get('/search?show_neutrals=1')->assertOk()
            ->assertSee('Neo Search Result')->assertSee("/profile-photo/$target->id/1", false);
    }

    public function test_potential_matches_use_a_selected_event_or_the_earliest_shared_event(): void
    {
        $viewer = $this->user();
        $target = $this->user();
        $earliest = $this->event(['event_date' => now()->addDay()->toDateString()]);
        $neo = $this->event(['event_class' => 'neotropolis']);
        foreach ([$earliest, $neo] as $event) {
            $this->attend($viewer, $event);
            $this->attend($target, $event);
        }
        $this->choice($viewer, $target, 1);
        $this->themedProfile($target, Appearance::Neotropolis, ['name' => 'Neo Card']);
        $this->themedProfile($target, Appearance::Wasteland, ['name' => 'Wasteland Card']);
        $this->signIn($viewer)->get('/potential-match')->assertOk()->assertSee('Wasteland Card')->assertDontSee('Neo Card');
        $this->get("/potential-match?event_id=$neo")->assertOk()->assertSee('/css/neotropolis.css', false)
            ->assertSee('Neo Card')->assertDontSee('Wasteland Card');
    }

    public function test_viewing_an_eligible_review_preserves_rating_and_removes_it_from_queue(): void
    {
        $viewer = $this->user();
        $unrated = $this->user(['name' => 'Brand New']);
        $review = $this->user(['name' => 'Review Candidate', 'number_photos' => 5]);
        $already_seen = $this->user(['name' => 'Already Reviewed']);
        $blocked = $this->user(['name' => 'Blocked Reviewer']);
        $met = $this->user(['name' => 'Already Met']);
        $absent = $this->user(['name' => 'Not Attending']);
        $past = $this->event(['event_date' => now()->subDays(4)->toDateString()]);
        $future = $this->event();
        foreach ([$viewer, $review, $already_seen, $blocked, $met, $absent] as $person) {
            $this->attend($person, $past);
        }
        foreach ([$viewer, $unrated, $review, $already_seen, $blocked, $met] as $person) {
            $this->attend($person, $future);
        }
        $old = now()->subDays(8)->toDateTimeString();
        $this->choice($viewer, $review, 2, $old);
        $this->choice($viewer, $already_seen, 1, now()->subDay()->toDateTimeString());
        $this->choice($viewer, $blocked, 1, $old);
        $this->choice($blocked, $viewer, 0, $old);
        $this->choice($viewer, $met, -1, $old);
        $this->choice($viewer, $absent, 1, $old);
        self::assertSame([$unrated->id, $review->id], array_column(Util::profiles_to_rate($viewer->id, null, false, false), 'id'));
        $this->signIn($viewer)->get('/profile/compatible')->assertOk()->assertSee('Brand New')
            ->assertDontSee('Have you met since you last rated them?');
        $this->post('/profile/compatible', ['chosen' => $unrated->id, 'Yes' => '1'])->assertOk()
            ->assertSee('Review Candidate')->assertSee('Have you met since you last rated them?');
        $rating = DB::table('choose')->where('chooser_id', $viewer->id)->where('chosen_id', $review->id)->first();
        self::assertSame(2, $rating->choice);
        self::assertGreaterThan($old, $rating->updated_at);
        $this->get('/profile/compatible')->assertRedirect('/');
    }
}
