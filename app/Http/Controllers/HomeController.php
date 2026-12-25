<?php

namespace App\Http\Controllers;

use App\Appearance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Util;
use Log;

class HomeController extends Controller
{
    public function index()
    {
        $logged_in_user            = Auth::user();
        $logged_in_user_id         = Auth::id();
        $titles                    = \App\Util::titles();
        $success_message           = null;

        if ($logged_in_user) {
            // All good
        } else {
            // Logged out home page shows this stuff
            $leaderboard           = \App\Util::leaderboard(\App\Util::PUBLIC_LEADERBOARD_SIZE);
            $upcoming_events       = DB::select('
                select event_id, event_long_name
                from event
                where public = 1
                and event_date >= curdate()
                order by event_date, event_long_name
            ');
            foreach ($upcoming_events as $upcoming_event) {
                $upcoming_event->event_long_name_hyphenated = preg_replace('/\s+/', '-', $upcoming_event->event_long_name);
            }
            return view('intro', [
                'leaderboard'      => $leaderboard,
                'titles'           => $titles,
                'upcoming_events'  => $upcoming_events,
            ]);
        }

        $leaderboard               = \App\Util::leaderboard( 5 );

        if (\App\Util::is_site_owner($logged_in_user_id) and isset($_GET['masquerade'])) {
            $logged_in_user_id     = $_GET['masquerade'];
            $logged_in_user_query  = DB::select('select * from users where id=?', [$logged_in_user_id]);
            if ($logged_in_user_query) {
                $logged_in_user = $logged_in_user_query[0];
            } else {
                abort(404);
            }
        }

        $random_ok                 = $logged_in_user->random_ok;

        if (isset($_POST['comment_id'])) {
            $comment_id = $_POST['comment_id'];
            if (isset($_POST['accept'])) {
                if ($_POST['accept'] === 'Approve') {
                    DB::update('update comment set approved = 1 where comment_id = ? and commented_on_user_id = ?', [$comment_id, $logged_in_user_id]);
                    $success_message = 'Comment approved.';
                } else {
                    DB::delete('delete from comment where comment_id = ? and commented_on_user_id = ?', [$comment_id, $logged_in_user_id]);
                    $success_message = 'Comment deleted.';
                }
            }
        }

        $attending_event_id       = null;
        $attending_event_name     = null;
        if (isset($_POST['attending_event_id']) && isset($_POST['attending_event_name'])) {
            $attending_event_id   = $_POST['attending_event_id'];
            $attending_event_name = $_POST['attending_event_name'];
        }
        $upcoming_events_and_signup_status = \App\Util::upcoming_events_with_pretty_name_and_date_and_signup_status( $logged_in_user, $attending_event_id, $attending_event_name );
        $number_photos                     = $logged_in_user->number_photos;

        if (isset($_POST['attending_event_form']) && $number_photos) {
            if ($upcoming_events_and_signup_status) {
                foreach ($upcoming_events_and_signup_status as $upcoming_event) {
                    $event_id         = $upcoming_event->event_id;
                    $attending_result = DB::select('select * from attending where user_id = ? and event_id = ?', [$logged_in_user_id, $event_id]);
                    $attending        = null;
                    if ($attending_result) {
                        $attending    = array_shift($attending_result);
                    }
                    if (isset($_POST["attending_event_id_$event_id"]) && $_POST["attending_event_id_$event_id"]) {
                        if ($attending) {
                            // All good
                        } else {
                            $match_requested_time = session('match_requested_time');
                            DB::insert('insert into attending (user_id, event_id, match_requested) values (?, ?, from_unixtime(?))', [$logged_in_user_id, $event_id, $match_requested_time]);
                        }
                    } else {
                        if ($attending) {
                            if ($attending->user_id_of_match || $upcoming_event->already_matched_but_dont_know_it) {
                                // Can't delete, already matched
                                // Also, I think a deactivated but checked checkbox is not actually POSTed as though it were a normal checked checkbox
                            } else {
                                DB::delete('delete from attending where user_id = ? and event_id = ?', [$logged_in_user_id, $event_id]);
                            }
                        } else {
                            // All good
                        }
                    }
                }
            }
            $upcoming_events_and_signup_status = \App\Util::upcoming_events_with_pretty_name_and_date_and_signup_status( $logged_in_user );
        }

        // Check if they've already requested a match and can't re-request it yet
        foreach ($upcoming_events_and_signup_status as $upcoming_event) {
            $event_id = $upcoming_event->event_id;
            if (!$upcoming_event->bounty_hunt) {
                $upcoming_event->time_until_can_re_request_match = \App\Util::time_until_can_re_request_match( $logged_in_user_id, $event_id );
            }
        }

        $matched_to_users          = \App\Util::matched_to_users( $logged_in_user_id );
        foreach ($matched_to_users as $matched_to_user) {
            if (isset($_POST['Met']) or isset($_POST['No'])) {
                \App\Util::rate_user($logged_in_user_id, $_POST);
                $matched_to_users = \App\Util::matched_to_users( $logged_in_user_id );
            } 
        }

        $wasteland_name                      = $logged_in_user->name;
        $wasteland_name_hyphenated           = preg_replace('/\s/', '-', $wasteland_name);
        #Log::debug("Home controller gom: '".$logged_in_user->gender_of_match."'");
        $unrated_users                       = [];
        $users_who_say_they_know_you         = [];
        $users_you_can_comment_on_but_havent = [];
        $recently_updated_users              = \App\Util::recently_updated_users( $logged_in_user_id, 1 );

        //Log::debug("Finding unrated users for user '$logged_in_user_id'");
        $unrated_users = \App\Util::unrated_users( $logged_in_user->id, $logged_in_user->gender_of_match, $logged_in_user->hoping_to_find_love, $logged_in_user->share_info_with_favorites );
        $enjoy_meeting_profiles = $number_photos && count($unrated_users) >= 3
            ? $this->sharedEventProfileCards($logged_in_user->id, array_slice($unrated_users, 0, 6))
            : [];

        //Log::debug("Unrated user count: ".count($unrated_users));
        if ($unrated_users) {
            // We'll just show the unrated users
        } else {
            $users_who_say_they_know_you = \App\Util::users_who_say_they_know_you( $logged_in_user->id );
            if ($users_who_say_they_know_you) {
                // We'll just show users who say they know you
            } else {
                $users_you_can_comment_on_but_havent = \App\Util::users_you_can_comment_on_but_havent( $logged_in_user->id);
            }
        }

        $have_met_profiles = $number_photos
            ? $this->sharedEventProfileCards($logged_in_user->id, array_slice($users_who_say_they_know_you, 0, 6), 'user_id')
            : [];
        $comment_profiles = [];
        if ($number_photos && $users_you_can_comment_on_but_havent) {
            $candidates = array_slice($users_you_can_comment_on_but_havent, 0, 6);
            $appearances = array_fill_keys(array_column($candidates, 'user_id'), Appearance::current());
            $comment_profiles = $this->profileCards($candidates, $appearances, 'user_id');
        }

        $mutuals = [];
        if ($logged_in_user->share_info_with_favorites) {
            $appearance = Appearance::current();
            $mutuals = DB::select("
                select
                    users.id,
                    users.name,
                    users.number_photos,
                    event_profiles.name as themed_name,
                    event_profiles.number_photos as themed_number_photos
                from
                    choose they_chose_logged_in_user
                    join users on
                    (
                        they_chose_logged_in_user.chooser_id = users.id
                        and users.share_info_with_favorites
                        and users.id > ?
                    )
                    join choose logged_in_user_chose on
                    (
                        users.id = logged_in_user_chose.chosen_id
                        and logged_in_user_chose.chooser_id = ?
                        and logged_in_user_chose.choice = 3
                    )
                    left join event_profiles on
                    (
                        event_profiles.user_id = users.id
                        and event_profiles.event_class = ?
                    )
                where
                    they_chose_logged_in_user.choice = 3
                    and they_chose_logged_in_user.chosen_id = ?
                order by
                    users.name,
                    users.id
            ", [ Util::MAX_RESERVED_TEST_USER_ID, $logged_in_user_id, $appearance->value, $logged_in_user_id ]);
            foreach ($mutuals as $mutual) {
                $mutual->wasteland_name_hyphenated = preg_replace('/\s/', '-', $mutual->name);
                $mutual->display_name = $mutual->themed_name ?? $mutual->name;
                $mutual->photo_url = null;
                if ($mutual->themed_number_photos > 0) {
                    $mutual->photo_url = route('event-profile.photo', [
                        'profile_id' => $mutual->id,
                        'event_class' => $appearance->value,
                        'photo_number' => 1,
                    ], false);
                } elseif ($mutual->number_photos > 0) {
                    $mutual->photo_url = "/profile-photo/{$mutual->id}/1";
                }
            }
        }

        $comments_to_approve = DB::select('
            select
                comment.comment_id,
                comment.comment_content,
                comment.created_at,
                comment.number_photos comment_number_photos,
                comment.commenting_user_id,
                users.id,
                users.name,
                users.number_photos user_number_photos
            from
                comment
                join users on commenting_user_id=users.id
            where
                commented_on_user_id=?
                and !approved
            order by
                comment.created_at
            ', [$logged_in_user_id]
        );
        if ($comments_to_approve) {
            Util::add_comment_author_display($comments_to_approve, Appearance::current());
        }

        return view('home', [
            'logged_in_user_id'                   => $logged_in_user_id,
            'wasteland_name_hyphenated'           => $wasteland_name_hyphenated,
            'number_photos'                       => $number_photos,
            'unrated_users'                       => $unrated_users,
            'enjoy_meeting_profiles'              => $enjoy_meeting_profiles,
            'have_met_profiles'                   => $have_met_profiles,
            'users_who_say_they_know_you'         => $users_who_say_they_know_you,
            'users_you_can_comment_on_but_havent' => $users_you_can_comment_on_but_havent,
            'comment_profiles'                    => $comment_profiles,
            'matched_to_users'                    => $matched_to_users,
            'mutuals'                             => $mutuals,
            'comments_to_approve'                 => $comments_to_approve,
            'success_message'                     => $success_message,
            'upcoming_events_and_signup_status'   => $upcoming_events_and_signup_status,
            'random_ok'                           => $random_ok,
            'recently_updated_users'              => $recently_updated_users,
            'titles'                              => $titles,
            'leaderboard'                         => $leaderboard,
            'titles'                              => $titles,
        ]);
    }

    private function sharedEventProfileCards(int $viewer_id, array $candidates, string $id_field = 'id'): array
    {
        $appearances = Appearance::forSharedUpcomingEvents($viewer_id, array_column($candidates, $id_field));
        return $this->profileCards($candidates, $appearances, $id_field);
    }

    private function profileCards(array $candidates, array $appearances, string $id_field): array
    {
        $event_profiles = Util::event_profiles_for_appearances($appearances);
        $profiles = [];
        foreach ($candidates as $candidate) {
            if (!$candidate->number_photos) {
                continue;
            }
            $profile_id = $candidate->{$id_field};
            $appearance = $appearances[$profile_id] ?? null;
            $event_profile = $appearance ? $event_profiles->get($profile_id . ':' . $appearance->value) : null;
            $profiles[] = [
                'user_id' => $profile_id,
                'wasteland_name_hyphenated' => $candidate->wasteland_name_hyphenated ?? null,
                'bounty_hunt_event' => $candidate->bounty_hunt_event ?? null,
                'name' => $event_profile->name ?? $candidate->name,
                'photo_url' => ($event_profile->number_photos ?? 0) > 0
                    ? route('event-profile.photo', [
                        'profile_id' => $profile_id,
                        'event_class' => $appearance->value,
                        'photo_number' => 1,
                    ], false)
                    : "/profile-photo/$profile_id/1",
            ];
        }
        return $profiles;
    }
}
