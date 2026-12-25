<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use File;
use Log;

class Util {

    const SITE_OWNER_USER_ID = 1;
    const RESERVED_FIREBIRD_NAME_MESSAGE = 'Only the site owner can be named Firebird.';
    // User IDs 1 through this value are reserved for the owner and test accounts.
    const MAX_RESERVED_TEST_USER_ID = 10;
    const PUBLIC_LEADERBOARD_SIZE = 10;

    public static function check_session_match_requested_time()              { return true; }
    public static function min_signups_to_run_event()                        { return   20; }
    public static function days_before_event_when_everyone_can_get_match()   { return    7; }
    public static function days_before_event_when_top_ranked_can_get_match() { return   21; }
    public static function max_event_days_away()                             { return  180; }

    public static function is_site_owner($user_id) {
        return self::user_id_as_integer($user_id) === self::SITE_OWNER_USER_ID;
    }

    public static function is_firebird_name_reserved_for($name, $user_id = null) {
        return !self::is_site_owner($user_id) && preg_match('/irebird/i', $name) === 1;
    }

    public static function profile_visibility($profile_id, $viewer, $viewing_as_id = null) {
        if (self::is_site_owner($profile_id)) {
            return 'visible';
        }

        if (!$viewer) {
            return 'hidden';
        }

        if ($profile_id != $viewer->id && !$viewer->number_photos) {
            return 'upload_required';
        }

        $viewing_as_id = $viewing_as_id ?? $viewer->id;
        if ($profile_id == $viewing_as_id) {
            return 'visible';
        }

        $blocked = DB::select('select 1 from choose where chooser_id = ? and chosen_id = ? and choice = 0 limit 1', [$profile_id, $viewing_as_id]);
        return $blocked ? 'hidden' : 'visible';
    }

    public static function is_reserved_test_id($user_id) {
        $user_id = self::user_id_as_integer($user_id);
        return $user_id !== null && $user_id <= self::MAX_RESERVED_TEST_USER_ID;
    }

    private static function user_id_as_integer($user_id) {
        if (is_int($user_id) && $user_id > 0) {
            return $user_id;
        }
        if (is_string($user_id) && preg_match('/^[1-9][0-9]*$/', $user_id)) {
            return intval($user_id);
        }
        return null;
    }

    private static function the_algorithm_sort($a, $b) {

        // Put users with zero photos at the bottom
        if (($b->number_photos - $a->number_photos !== 0) && (($b->number_photos === 0) || ($a->number_photos === 0))) {
            return $b->number_photos - $a->number_photos;
        }

        // Double check for things that can't happen
        if ($a->user_looking_to_be_matcheds_rating_of_this_user ===  0) { die('Found a No rating'); }
        if ($b->user_looking_to_be_matcheds_rating_of_this_user ===  0) { die('Found a No rating'); }
        if ($a->this_users_rating_of_user_looking_to_be_matched ===  0) { die('Found a No rating'); }
        if ($b->this_users_rating_of_user_looking_to_be_matched ===  0) { die('Found a No rating'); }
        if ($a->user_looking_to_be_matcheds_rating_of_this_user === -1) { die('Found a Know rating'); }
        if ($b->user_looking_to_be_matcheds_rating_of_this_user === -1) { die('Found a Know rating'); }
        if ($a->this_users_rating_of_user_looking_to_be_matched === -1) { die('Found a Know rating'); }
        if ($b->this_users_rating_of_user_looking_to_be_matched === -1) { die('Found a Know rating'); }

        // Sort by this user's rating desc, then by that user's rating of this user desc
        if ($b->user_looking_to_be_matcheds_rating_of_this_user - $a->user_looking_to_be_matcheds_rating_of_this_user != 0) {
            return $b->user_looking_to_be_matcheds_rating_of_this_user - $a->user_looking_to_be_matcheds_rating_of_this_user;
        }
        if ($b->this_users_rating_of_user_looking_to_be_matched - $a->this_users_rating_of_user_looking_to_be_matched != 0) {
            return $b->this_users_rating_of_user_looking_to_be_matched - $a->this_users_rating_of_user_looking_to_be_matched;
        }

        // Get these values out for less confusion
        if (($a->choosers_desired_gender_of_match != $b->choosers_desired_gender_of_match)
         || ($a->gender_of_chooser                != $b->gender_of_chooser)
         || ($a->hoping_to_find_love              != $b->hoping_to_find_love)) {
            die("To-be-matched user's attributes incorrectly passed to sort");
        }
        $gender_of_chooser                = $a->gender_of_chooser;
        $choosers_desired_gender_of_match = $a->choosers_desired_gender_of_match;
        $chooser_is_hoping_to_find_love   = $a->hoping_to_find_love;

        // If chooser has a gender they prefer to meet
        if ($choosers_desired_gender_of_match) {
            // Move this user's preferred match gender to the top
            if (($a->gender == $choosers_desired_gender_of_match) && ($b->gender != $choosers_desired_gender_of_match)) {
                return -1;
            } else if (($b->gender == $choosers_desired_gender_of_match) && ($a->gender != $choosers_desired_gender_of_match)) {
                return 1;
            }
        // else chooser has no gender they prefer to meet, so if they are M see if we can match them to another M who also has no preference, since we have too many M and this is a way to match up 2 of them without disappointing either of them
        } else {
            if ($gender_of_chooser == 'M' ) {
                if ((!$a->gender_of_match && $a->gender == 'M') && ($b->gender_of_match || $b->gender == 'W')) {
                    return -1;
                } else if ((!$b->gender_of_match && $b->gender == 'M') && ($a->gender_of_match || $a->gender == 'W')) {
                    return 1;
                }
            }
        }

        // If this user is their potential match's preferred match gender, move this potential match up
        if (($a->gender_of_match == $gender_of_chooser) && ($b->gender_of_match != $gender_of_chooser)) {
            return -1;
        } else if (($b->gender_of_match == $gender_of_chooser) && ($a->gender_of_match != $gender_of_chooser)) {
            return 1;
        }

        // Score descending
        if ($b->score - $a->score !== 0) {
            return $b->score - $a->score;
        }

        // Id ascending
        return $a->user_id - $b->user_id;
    }

    public static function the_algorithm($logged_in_user, $event_id) {
        $logged_in_user_id = $logged_in_user->id;

        // Get all users who are potential matches for the logged in user
        $left_maybe = $logged_in_user->random_ok ? 'left' : '';
        //
        // attending_for_event:
        // A join to get each potential match's attending record for the event being matched.
        //
        // matching_event:
        // A join to get the event type so the availability rules can distinguish regular events from bounty hunts.
        //
        // attending_already_matched_but_dont_know:
        // A join to detect (and eliminate in the where clause) users that are attending this event but are already listed as a match in SOMEONE ELSE'S attending row
        //
        // attending_was_matched_in_the_past_according_to_potential_match:
        // A join to detect (and eliminate in the where clause) users that have a record of being matched to the logged in user in the past
        //
        // attending_was_matched_in_the_past_according_to_logged_in_user:
        // A join to detect (and eliminate in the where clause) users that the logged in user has a record of being matched to in the past
        //
        $mutual_unmet_matches = DB::select("
            select
                users.id user_id,
                name,
                email,
                gender,
                gender_of_match,
                height,
                birth_year,
                users.description,
                score,
                random_ok,
                number_photos,
                c1.choice user_looking_to_be_matcheds_rating_of_this_user,
                c2.choice this_users_rating_of_user_looking_to_be_matched
            from
                users
                join attending attending_for_event on (users.id = attending_for_event.user_id and attending_for_event.event_id = ?)
                join event matching_event on (matching_event.event_id = attending_for_event.event_id)
                left join attending attending_already_matched_but_dont_know on (users.id = attending_already_matched_but_dont_know.user_id_of_match and attending_already_matched_but_dont_know.event_id = ?)
                left join attending attending_was_matched_in_the_past_according_to_potential_match on (attending_was_matched_in_the_past_according_to_potential_match.user_id = users.id and attending_was_matched_in_the_past_according_to_potential_match.user_id_of_match = ?)
                left join attending attending_was_matched_in_the_past_according_to_logged_in_user on (attending_was_matched_in_the_past_according_to_logged_in_user.user_id = ? and attending_was_matched_in_the_past_according_to_logged_in_user.user_id_of_match = users.id)
                $left_maybe join choose c1 on (users.id = c1.chosen_id and c1.chooser_id = ?)
                left join choose c2 on (users.id = c2.chooser_id and c2.chosen_id = ?)
            where
                users.id > ?
                and (users.random_ok = 1 or c2.choice is not null)
                and (c1.choice is null or c1.choice > 0)
                and (c2.choice is null or c2.choice > 0)
                and users.id != ?
                and (matching_event.bounty_hunt = 1 or attending_for_event.user_id_of_match is null)
                and (matching_event.bounty_hunt = 1 or coalesce(attending_for_event.rematch_eligible, 1) <> 0)
                and attending_already_matched_but_dont_know.user_id_of_match is null
                and attending_was_matched_in_the_past_according_to_potential_match.user_id_of_match is null
                and attending_was_matched_in_the_past_according_to_logged_in_user.user_id_of_match is null
                and users.number_photos > 0
        ", [$event_id, $event_id, $logged_in_user_id, $logged_in_user_id, $logged_in_user_id, $logged_in_user_id, self::MAX_RESERVED_TEST_USER_ID, $logged_in_user_id]);
        Log::debug(count($mutual_unmet_matches)." possible matches found for ".$logged_in_user->name);
        if ($mutual_unmet_matches) {
            foreach ($mutual_unmet_matches as $match) {
                $match->choosers_desired_gender_of_match = $logged_in_user->gender_of_match;
                $match->gender_of_chooser                = $logged_in_user->gender;
                $match->hoping_to_find_love              = $logged_in_user->hoping_to_find_love;
            }

            // Where the magic happens
            usort($mutual_unmet_matches, [__CLASS__, 'the_algorithm_sort']);

            Log::debug("Matching ".$logged_in_user->name." ($logged_in_user_id), gender '".$logged_in_user->gender."' looking for '".$logged_in_user->gender_of_match."' or '".$logged_in_user->gender_of_match_2."':");
            $logged_count = 0;
            foreach ($mutual_unmet_matches as $match) {
                $log_gender = $match->gender ? $match->gender : ' ';
                $log_gender_of_match = $match->gender_of_match ? $match->gender_of_match : ' ';
                $log_random_ok = $match->random_ok ? $match->random_ok : ' ';
                $log_user_looking_to_be_matcheds_rating_of_this_user = $match->user_looking_to_be_matcheds_rating_of_this_user ? $match->user_looking_to_be_matcheds_rating_of_this_user : ' ';
                $log_this_users_rating_of_user_looking_to_be_matched = $match->this_users_rating_of_user_looking_to_be_matched ? $match->this_users_rating_of_user_looking_to_be_matched : ' ';
                $log_user_id = $match->user_id;
                $log_name = $match->name;
                Log::debug("g:$log_gender gom:$log_gender_of_match lirateofthem:$log_user_looking_to_be_matcheds_rating_of_this_user theirrateofli:$log_this_users_rating_of_user_looking_to_be_matched rand:$log_random_ok name:$log_name - $log_user_id");
                $logged_count++;
            }

        }
        return $mutual_unmet_matches;
    }

    public static function user_score($user_id) {

        $user_scoring_data_result = DB::select('
            select
				id,
				number_photos,
                datediff(curdate(), users.created_at) days_since_signup
            from
                users
            where
                id = ?
        ', [$user_id]);
		$user_scoring_data = array_shift($user_scoring_data_result);
		$popularity_result = DB::select('
			select
				sum(choice) popularity
			from
				choose
			where
				choice > 0
				and chosen_id = ?
		', [$user_id]);
		$popularity_row = array_shift($popularity_result);
		$popularity = $popularity_row->popularity;
		$missions_completed = \App\Util::missions_completed($user_id);

		$score = 0;

        if ($user_scoring_data->number_photos === 0) {
			return $score;
        }

        $popularity_multiplier                    = 2;
        $missions_completed_rank_boost_multiplier = 100;
        $score += $user_scoring_data->days_since_signup;
        $score += $popularity         * $popularity_multiplier;
        $score += $missions_completed * $missions_completed_rank_boost_multiplier;

		return $score;
    }

    public static function rate_user($logged_in_user_id, $post) {
		$chosen_id = $post['chosen'];
		if ($chosen_id != $logged_in_user_id) {
            $choose_value = null;
            if (isset($post['YesYesYes'])) {
                $choose_value = 3;
            } elseif (isset($post['YesYes'])) {
                $choose_value = 2;
            } elseif (isset($post['Yes'])) {
                $choose_value = 1;
            } elseif (isset($post['No'])) {
                // If they were matched to this user at some point, they can always block them
                if (DB::select('select * from attending where user_id = ? and user_id_of_match = ?', [$logged_in_user_id, $chosen_id])) {
                    $choose_value = 0;
                // else they can only block users if they have enough blocks left
                } else {
                    if (\App\Util::nos_left_for_user($logged_in_user_id) > 0) {
                        $choose_value = 0;
                    }
                }
            } elseif (isset($post['Met'])) {
                $choose_value = -1;
            }
            if (!is_null($choose_value)) {
                DB::transaction(function () use ($logged_in_user_id, $chosen_id, $choose_value) {
                    // Serialize blocks and "found" ratings against changes to either assignment.
                    if ($choose_value === 0 || $choose_value === -1) {
                        DB::select('
                            select attending_id from attending
                            where (user_id = ? and user_id_of_match = ?)
                               or (user_id = ? and user_id_of_match = ?)
                            order by event_id, user_id for update
                        ', [$logged_in_user_id, $chosen_id, $chosen_id, $logged_in_user_id]);
                    }

                    DB::statement('
                        insert into choose (choice, chooser_id, chosen_id) values (?, ?, ?)
                        on duplicate key update choice = values(choice), updated_at = now()
                    ', [$choose_value, $logged_in_user_id, $chosen_id]);

                    if ($choose_value === 0) {
                        self::release_blocked_matches($logged_in_user_id, $chosen_id);
                        self::release_blocked_quarries($logged_in_user_id, $chosen_id);
                    }
                }, 3);
            }
		}
    }

    private static function release_blocked_matches($blocker_id, $partner_id): void {
        // The block is account-wide, but replacements are only for open, reciprocal missions.
        DB::update('
            update attending blocker
            join attending partner on partner.event_id = blocker.event_id
                and partner.user_id = blocker.user_id_of_match
                and partner.user_id_of_match = blocker.user_id
            join event on event.event_id = blocker.event_id
            left join choose found on found.chooser_id = partner.user_id
                and found.chosen_id = blocker.user_id and found.choice = -1
            set blocker.user_id_of_match = null, blocker.rematch_eligible = 0,
                partner.user_id_of_match = null, partner.rematch_eligible = 1
            where blocker.user_id = ? and partner.user_id = ?
                and event.bounty_hunt = 0 and event.event_date >= now() - interval 1 day
                and found.choose_id is null
        ', [$blocker_id, $partner_id]);
    }

    private static function release_blocked_quarries($blocker_id, $blocked_id): void {
        // Blocking your own quarry ends only that assignment, with no replacement.
        DB::update('
            update attending hunter
            join event on event.event_id = hunter.event_id
            set hunter.user_id_of_match = null, hunter.rematch_eligible = 0
            where hunter.user_id = ? and hunter.user_id_of_match = ?
                and event.bounty_hunt = 1 and event.event_date >= now() - interval 1 day
        ', [$blocker_id, $blocked_id]);

        // If you blocked someone hunting you, they can choose again unless they already found you.
        DB::update('
            update attending hunter
            join event on event.event_id = hunter.event_id
            left join choose found on found.chooser_id = hunter.user_id
                and found.chosen_id = hunter.user_id_of_match and found.choice = -1
            set hunter.user_id_of_match = null, hunter.rematch_eligible = 1
            where hunter.user_id = ? and hunter.user_id_of_match = ?
                and event.bounty_hunt = 1 and event.event_date >= now() - interval 1 day
                and found.choose_id is null
        ', [$blocked_id, $blocker_id]);
    }

    public static function release_matches_for_deleted_account($user_id): void {
        // Leave completed and historical assignments in the history.
        DB::update('
            update attending partner
            join event on event.event_id = partner.event_id
            left join choose found on found.chooser_id = partner.user_id
                and found.chosen_id = partner.user_id_of_match and found.choice = -1
            set partner.user_id_of_match = null, partner.rematch_eligible = 1
            where partner.user_id_of_match = ?
                and event.event_date >= now() - interval 1 day
                and found.choose_id is null
        ', [$user_id]);
    }

    public static function rematch_denied($status): bool {
        return $status !== null && (int) $status === 0;
    }

    public static function upcoming_events_with_pretty_name_and_date_and_signup_status( $user, $event_id = null ) {
		$user_id                  = $user->id;
		$max_event_days_away      = \App\Util::max_event_days_away();
		$dbewEcgm                 = \App\Util::days_before_event_when_everyone_can_get_match();
		$dbewTRcgm                = \App\Util::days_before_event_when_top_ranked_can_get_match();
        $event_id_clause          = '';
        $bindings = [$dbewEcgm, $user_id, $max_event_days_away];
        if ($event_id !== null) {
            $event_id_clause = 'and event.event_id = ?';
            $bindings[] = $event_id;
        }
        $event_results            = DB::select("
            select
                event.event_id,
                event.event_class,
                event_name,
                event.description,
                event_date,
                event.created_by,
				unix_timestamp(event_date)-(? * 60 * 60 * 24) time_when_everyone_can_match,
                unix_timestamp(now()) now_time,
				url,
                attending.event_id attending_event_id,
                attending.user_id_of_match,
                attending.rematch_eligible,
                created_by_user.name created_by_name,
                bounty_hunt
            from
                event
                left join users created_by_user on (event.created_by = created_by_user.id)
                left join attending on event.event_id = attending.event_id and attending.user_id = ?
            where
                    event_date >= now() - interval 1 day
                and event_date <  now() + interval ? day
                $event_id_clause
            order by
                event_date
        ", $bindings);
		foreach ($event_results as $event_result) {
            $event_result->event_name_hyphenated = self::event_name_for_url($event_result->event_name);
            self::add_event_signup_status($event_result);
			$event_result->can_claim_match      = false;
            $event_result->already_matched_but_dont_know_it = \App\Util::already_matched_but_dont_know_it($user_id, $event_result->event_id);
            if ($event_result->signups_still_needed || self::rematch_denied($event_result->rematch_eligible)) {
				// Nothing to do yet
			} else {
				if ($event_result->user_id_of_match) {
                    // All good
				} else {
                    if ($event_result->attending_event_id) {
                        if ($event_result->already_matched_but_dont_know_it) {
                            $event_result->can_claim_match                 = true;
                        } else {
                            $time                                          = $event_result->now_time;
                            $score                                         = $user->score;
                            $max_score_attending_result                    = DB::select('select max(score) max_score from users join attending on users.id = attending.user_id and event_id = ?', [$event_result->event_id]);
                            $max_score                                     = $max_score_attending_result[0]->max_score;
                            if ($max_score < 1 ) {
                                $max_score                                 = 1; // Prevent divide by zero and stuff
                            }
                            $time_when_everyone_can_match                  = $event_result->time_when_everyone_can_match;
                            //Log::debug("time:'$time' score:'$score' ms:'$max_score' twecm:'$time_when_everyone_can_match'");
                            if ($time > $time_when_everyone_can_match) {
                                $event_result->can_claim_match             = true;
                            } else {
                                $day_range                                 = $dbewTRcgm - $dbewEcgm;
                                $slice_duration                            = ($day_range * 24 * 60 * 60) / $max_score;
                                $advance_seconds_user_can_match            = intval($score * $slice_duration);
                                //Log::debug("Range:'$day_range' Score:'$score' Slice duration:'$slice_duration' This user's advance seconds:'$advance_seconds_user_can_match'");
                                $event_result->time_when_user_can_match    = $time_when_everyone_can_match - $advance_seconds_user_can_match;
                                $event_result->seconds_till_user_can_match = $event_result->time_when_user_can_match - $time;
                                if ( $event_result->seconds_till_user_can_match < 0 ) {
                                    $event_result->can_claim_match         = true;
                                }
                            }
                        }
                    }
				}
			}
		}
		return $event_results;
    }

    public static function event_name_for_url(string $name): string {
        // The ID identifies the event. Keep the name readable and safe as a single path segment.
        return trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name), '-') ?: 'event';
    }

    private static function add_event_signup_status(object $event): void {
        $status = DB::selectOne('
            select
                count(case when attending.user_id > ? then 1 end) as signup_count,
                count(case when attending.user_id_of_match is not null
                    or attending.rematch_eligible is not null then 1 end) as assignment_count
            from attending
            join users on users.id = attending.user_id
            where attending.event_id = ?
        ', [self::MAX_RESERVED_TEST_USER_ID, $event->event_id]);

        $event->attending_count = $status->signup_count;
        // Keep matching open while an assignment or a replacement record remains.
        $event->signups_still_needed = $status->assignment_count > 0
            ? 0
            : max(0, self::min_signups_to_run_event() - $status->signup_count);
    }

    public static function events_user_is_attending($user_id) {
        return DB::select('
            select
                event.event_id,
                event_name
            from
                attending
                join event on attending.event_id = event.event_id
            where
                attending.user_id = ?
                and event_date > now()
            order by
                event_date
        ', [$user_id]);
    }

    public static function matched_to_users( $chooser_user_id ) {
        // Left join in case account has been deleted
        // Log::debug("Finding matches for user '$chooser_user_id/'");
        // Used to check if event date had arrived: if(event_date <= curdate(), 1, 0) ok_to_mark_user_found,
        $matched_to_users = DB::select('
            select
                users.id,
                coalesce(event_profiles.name, convert(users.name using utf8mb4) collate utf8mb4_unicode_ci) as name,
                users.email,
                users.number_photos,
                event_profiles.number_photos as event_number_photos,
                user_id_of_match,
                attending.event_id,
                attending.match_requested,
                event_name,
                event.event_class,
                bounty_hunt,
                c1.choice logged_in_users_rating_of_this_user,
                c2.choice this_users_rating_of_logged_in_user,
                1 ok_to_mark_user_found,
                if(event_date >= curdate(), 1, 0) event_is_in_future
            from
                attending
                join event on attending.event_id = event.event_id
                left join users on attending.user_id_of_match = users.id
                left join event_profiles on event_profiles.user_id = users.id
                    and event_profiles.event_class = convert(case
                        when binary event.event_class in (?, ?, ?) then event.event_class
                        else ?
                    end using utf8mb4) collate utf8mb4_unicode_ci
                left join choose c1 on (c1.chooser_id = attending.user_id and c1.chosen_id = attending.user_id_of_match)
                left join choose c2 on (c2.chooser_id = attending.user_id_of_match and c2.chosen_id = attending.user_id)
            where
                user_id_of_match is not null
                and attending.user_id = ?
            order by
                event.event_date desc
        ', [Appearance::Wasteland->value, Appearance::Neotropolis->value, Appearance::Corporate->value, Appearance::Corporate->value, $chooser_user_id]);
        foreach ($matched_to_users as $user) {
            $appearance = Appearance::tryFrom($user->event_class ?? '') ?? Appearance::Corporate;
            $user->photo_url = self::profile_thumbnail_url($user->id, $user->number_photos, $appearance, $user->event_number_photos);
            if ($user->event_number_photos > 0) {
                $user->number_photos = $user->event_number_photos;
            }

            if ($user->logged_in_users_rating_of_this_user == -1) {
                $user->url = '/profile/'.$user->id;
            } else {
                $user->url = '/profile/match?event_id='.$user->event_id;
            }
        }
        return $matched_to_users;
    }

    public static function profiles_to_rate( $chooser_user_id, $gender_of_match, $i_am_hoping_to_find_love, $share_info_with_favorites ) {
        $shared_upcoming_event = '
            i_am_attending.event_id = they_are_attending.event_id
            and event_date >= curdate()
            and (event.bounty_hunt = 1 or they_are_attending.user_id_of_match is null)
            and (event.bounty_hunt = 1 or (
                coalesce(i_am_attending.rematch_eligible, 1) <> 0
                and coalesce(they_are_attending.rematch_eligible, 1) <> 0
            ))
            and not exists (
                select 1
                from attending candidate_match
                where candidate_match.event_id = they_are_attending.event_id
                and candidate_match.user_id_of_match = users.id
            )
        ';
        $rating_filter = "(($shared_upcoming_event) and (
            my_choice.choice is null
            or my_choice.choice > 0 and exists (
                select 1
                from attending past_mine
                join attending past_theirs on past_theirs.event_id = past_mine.event_id
                    and past_theirs.user_id = users.id
                join event past_event on past_event.event_id = past_mine.event_id
                where past_mine.user_id = my_choice.chooser_id
                    and past_event.event_date < curdate()
                    and past_event.event_date > my_choice.updated_at
            )
        ))";
        $maybe_left = '';
        if ($i_am_hoping_to_find_love && $share_info_with_favorites) {
            $rating_filter = "($rating_filter or (
                my_choice.choice is null and users.hoping_to_find_love and users.share_info_with_favorites
            ))";
            $maybe_left = 'left';
        }
        $gender_order_by = '';
        if ($gender_of_match) {
            if (preg_match('/^M|W|O$/', $gender_of_match)) {
                if (time() % 8 == 0) {
                    // Sometimes, you just gotta rate your non-preferred gender
                } else {
                    $gender_order_by = "
                        case
                            when gender='$gender_of_match' then 1
                            when gender='O' then 2
                            when gender is null then 3
                            when gender='' then 4
                            else 5
                        end
                        ,
                    ";
                }
            }
        }
        //Log::debug("Gender order by: '$gender_order_by'");

        // The second choose join hides users who have already said no to you so you don't even get to see them
        $profiles_to_rate_sql = "
            select distinct
                users.id,
                users.name,
                users.gender,
                users.gender_of_match,
                users.gender_of_match_2,
                users.height,
                users.birth_year,
                users.description,
                users.how_to_find_me,
                users.hoping_to_find_friend,
                users.hoping_to_find_love,
                users.hoping_to_find_enemy,
                users.number_photos,
                users.video_id,
                (my_choice.choice is not null) as needs_rating_review
            from
                users
                left join choose my_choice on (
                    users.id = my_choice.chosen_id
                    and my_choice.chooser_id = ?
                )
                left join choose their_choice on (
                    users.id = their_choice.chooser_id
                    and their_choice.chosen_id = ?
                )
                $maybe_left join attending i_am_attending on (
                    i_am_attending.user_id = ?
                )
                $maybe_left join attending they_are_attending on (
                    users.id = they_are_attending.user_id
                )
                $maybe_left join event on (
                    i_am_attending.event_id = event.event_id
                )
                left join attending i_have_attended on (
                    users.id = i_have_attended.user_id_of_match
                    and i_have_attended.user_id = ?
                )
            where
                id > ?
                and id <> ?
                and $rating_filter
                and
                (
                    their_choice.choice is null
                    or
                    their_choice.choice != 0
                )
                and number_photos > 0
                and i_have_attended.user_id_of_match is null
            order by
                needs_rating_review,
                $gender_order_by
                number_photos desc,
                id asc
        ";
        return DB::select($profiles_to_rate_sql, [$chooser_user_id, $chooser_user_id, $chooser_user_id, $chooser_user_id, self::MAX_RESERVED_TEST_USER_ID, $chooser_user_id]);
    }

    public static function users_who_say_they_know_you( $user_id ) {
        // Bounty hunts are a special case. You can't "win" a bounty hunt by being found, but when someone claims to have found you,
        // we know what event they claim to have found you at, and that can help you remember them.
        $results = DB::select('
            select
                users.id user_id,
                users.name,
                users.number_photos,
                event.event_name bounty_hunt_event
            from
                users
                join choose their_choice on (their_choice.chooser_id = users.id and their_choice.chosen_id = ? and their_choice.choice = -1)
                left join choose your_choice on (your_choice.chooser_id = ? and your_choice.chosen_id = users.id)
                left join attending on (attending.user_id_of_match = ? and attending.user_id = users.id)
                left join event on (attending.event_id = event.event_id and event.bounty_hunt = 1)
            where
                users.id <> ?
                and users.id > ?
                and (your_choice.choice is null or (your_choice.choice > 0 and your_choice.updated_at < their_choice.updated_at))
            order by
                their_choice.updated_at desc
        ', [$user_id, $user_id, $user_id, $user_id, self::MAX_RESERVED_TEST_USER_ID]);
        return $results;
    }

    public static function users_you_can_comment_on_but_havent( $user_id ) {
        $results = DB::select('
            select
                users.id user_id,
                users.name,
                users.number_photos
            from
                users
                join choose their_choice on (their_choice.chooser_id = users.id and their_choice.chosen_id = ?        and their_choice.choice = -1)
                join choose your_choice  on ( your_choice.chooser_id = ?        and  your_choice.chosen_id = users.id and  your_choice.choice = -1)
                left join comment on (commenting_user_id = ? and commented_on_user_id = users.id)
            where
                users.id <> ?
                and users.id > ?
                and comment.comment_id is null
                and your_choice.updated_at < your_choice.created_at + interval 3 month
                and your_choice.updated_at < their_choice.updated_at
        ', [$user_id, $user_id, $user_id, $user_id, self::MAX_RESERVED_TEST_USER_ID]);
        return $results;
    }

    public static function missions_completed( $user_id ) {
        $missions_result = DB::select('
			select
				count(*) missions_completed
			from
				attending
				join event on (attending.event_id = event.event_id)
				join choose on (attending.user_id = choose.chooser_id and attending.user_id_of_match = choose.chosen_id and choose.choice < 1)
      		where
				user_id = ?
        ', [ $user_id ]);
		$missions = array_shift($missions_result);
		return $missions->missions_completed;
    }

    public static function titles() {
        return [
            '',             #  0
            'PARTICIPANT',  #  1
            'FBIRD',        #  2
            'HERO',         #  3
            'VILLAIN',      #  4
            'ANTIHERO',     #  5
            'SUPERHERO',    #  6
            'SUPERVILLAIN', #  7
            'ANTIVILLAIN',  #  8
            'ENCHANTER',    #  9
            'WITCH',        # 10
            'GREMLIN',      # 11
            'MOTH WIZARD',  # 12
            'SEEKER',       # 13
            'NEIGHBOR',     # 14
            'SUNSHINE',     # 15
            'IMPERATOR',    # 16
            'LORD',         # 17
            'OVERLORD',     # 18
            'UNDERLORD',    # 19
        ];
    }

    public static function leaderboard( $number_of_leaders ) {
        $leaderboard = [];

        // Count missions using the same joins as missions_completed().
        $leaders = DB::select('
            select
                users.id,
                users.name,
                users.number_photos,
                users.title_index,
                coalesce(missions.missions_completed, 0) missions_completed
            from
                users
                left join (
                    select attending.user_id, count(*) missions_completed
                    from attending
                    join event on (attending.event_id = event.event_id)
                    join choose on (attending.user_id = choose.chooser_id and attending.user_id_of_match = choose.chosen_id and choose.choice < 1)
                    group by attending.user_id
                ) missions on (users.id = missions.user_id)
            where users.id > ?
            order by missions_completed desc, users.id asc
            limit ?
        ', [self::MAX_RESERVED_TEST_USER_ID, (int) $number_of_leaders]);
        foreach ($leaders as $profile) {
            $profile_id                = $profile->id;
            $wasteland_name            = $profile->name;
            $number_photos             = $profile->number_photos;
            $title_index               = isset($profile->title_index) ? $profile->title_index : 0;
            $missions_completed        = $profile->missions_completed;
            $profile                   = [
                'profile_id'                => $profile_id,
                'wasteland_name'            => $wasteland_name,
                'number_photos'             => $number_photos,
                'missions_completed'        => $missions_completed,
                'title_index'               => $title_index,
            ];
            array_push($leaderboard, $profile);
        }
        return $leaderboard;
    }

    public static function nos_left_for_user( $user_id ) {
        // Find out how many people are attending events that this user is attending, and base number of Nos left on that
        $user_count_result       = DB::select('
            select
                count(distinct users.id) user_count
            from
                attending i_am_attending
                join attending they_are_attending on (i_am_attending.event_id = they_are_attending.event_id and i_am_attending.user_id <> they_are_attending.user_id)
                join users on they_are_attending.user_id = users.id
                join event on they_are_attending.event_id = event.event_id
            where
                event_date >= curdate()
                and i_am_attending.user_id = ?
        ', [$user_id]);
        $user_count              = $user_count_result[0]->user_count;

        // Find out how many Nos have been used already on people attending events that this user is attenidng
        $nos_used                = 0;
        $nos_used_results        = DB::select('
            select
                count(distinct users.id) nos_used
            from
                choose
                join users on choose.chosen_id = users.id
                join attending they_are_attending on users.id = they_are_attending.user_id
                join attending i_am_attending on they_are_attending.event_id = i_am_attending.event_id
                join event on they_are_attending.event_id = event.event_id
            where
                event_date >= curdate()
                and choice = 0
                and chooser_id = ?
        ', [$user_id]);
        $nos_used_result         = array_shift($nos_used_results);
        $nos_used                = $nos_used_result->nos_used;

        $popularity          = 0;
        $popularity_results  = DB::select('select count(*) popularity from choose join users on choose.chooser_id = users.id where choice > 0 and chosen_id = ? and chooser_id <> ?', [$user_id, $user_id]);
        $popularity_result   = array_shift($popularity_results);
        $popularity          = $popularity_result->popularity;
        $gender              = null;
        $birth_year          = null;
        $hoping_to_find_love = null;
        $random_ok           = null;
        $nos_info_results    = DB::select('select gender, birth_year, hoping_to_find_love, random_ok from users where id = ?', [$user_id]);
        $nos_info_result     = array_shift($nos_info_results);
        $gender              = $nos_info_result->gender;
        $birth_year          = $nos_info_result->birth_year;
        $hoping_to_find_love = $nos_info_result->hoping_to_find_love;
        $random_ok           = $nos_info_result->random_ok;
        $bonus_nos_amount    = intdiv($user_count, 20) || 1;
        $min_available_nos   = intdiv($user_count, 10);
        $max_available_nos   = intdiv($user_count, 3);
        if ($min_available_nos <= 0) { $min_available_nos = 1; }
        if ($max_available_nos <= 0) { $max_available_nos = 1; }

        // Start with the minimum
        $nos                 = $min_available_nos;

        // If you're a woman you can probably be pickier and still get a match, and you might need to be pickier for safety's sake
        if ($gender == 'W') {
            $nos += $bonus_nos_amount;
        }

        // If you are young AND female you can probably be even pickier and still get a match
        if (($gender == 'W') && ($birth_year >= date("Y")-25)) {
            $nos += $bonus_nos_amount;
        }
        if (($gender == 'W') && ($birth_year >= date("Y")-35)) {
            $nos += $bonus_nos_amount;
        }
        if (($gender == 'W') && ($birth_year >= date("Y")-45)) {
            $nos += $bonus_nos_amount;
        }

        if ($nos < $min_available_nos) {
            $nos = $min_available_nos;
        }
        if ($nos > $max_available_nos) {
            $nos = $max_available_nos;
        }

        $nos -= $nos_used;

        if ($nos < 0) {
            $nos = 0;
        }

        return $nos;
    }

    public static function has_match_for_next_event_waiting( $user_id ) {
        $match_id = null;
        $my_result = DB::select('
            select
                user_id_of_match
            from
                attending
                join event on attending.event_id = event.event_id
            where
                event_date >= curdate()
                and user_id = ?
            order by
                event_date
        ', [$user_id]);
        if ($my_result) {
            $match_id = $my_result[0]->user_id_of_match;
        }
        $their_result = DB::select('
            select
                user_id
            from
                attending
                join event on attending.event_id = event.event_id
            where
                event_date >= curdate()
                and user_id_of_match = ?
            order by
                event_date
        ', [$user_id]);
        if ($their_result) {
            $match_id  = $their_result[0]->user_id;
        }
        return $match_id;
    }

    public static function recently_updated_users( $user_id, $count = 1 ) {
        $users = [];
        if (preg_match('/^\d+$/', $count)) {
            $users = DB::select('
                select
                    users.id
                from
                    users
                    join choose my_choice on (users.id = my_choice.chosen_id and my_choice.chooser_id = ? and my_choice.choice <> 0)
                    left join choose their_choice on (their_choice.chooser_id = users.id and their_choice.chosen_id = ? and their_choice.choice = 0)
                where
                    users.updated_at > my_choice.updated_at
                    and my_choice.updated_at < now() - interval 2 day
                    and their_choice.choice is null
                limit ?
            ', [$user_id, $user_id, $count]);
        }
        return $users;
    }

    public static function time_until_can_re_request_match( $user_id, $event_id ) {
        $seconds_between_submits     = 1800;
        $time_until_can_resubmit     = 0;
        $current_time_result         = DB::select('select unix_timestamp(now()) now_time');
        $current_time                = $current_time_result[0]->now_time;
        $match_requested_time_result = DB::select('
            select
                unix_timestamp(match_requested) match_requested_time
            from
                attending
            where
                user_id = ?
                and event_id = ?
        ', [$user_id, $event_id]);
        $match_requested_time = null;
        if ($match_requested_time_result) {
            $match_requested_time = $match_requested_time_result[0]->match_requested_time;
        }
        if ($match_requested_time) {
            // All good
        } else {
            // Double check the session to avoid people just deleting their attending row. Still not perfect security but not a huge issue if they retry too often.
            if (\App\Util::check_session_match_requested_time()) {
                $match_requested_time = session('match_requested_time');
            }
        }
        if ($match_requested_time) {
            if ($match_requested_time && $current_time - $match_requested_time < $seconds_between_submits) {
                $time_until_can_resubmit = $seconds_between_submits - ($current_time - $match_requested_time);
            }
        }
        return $time_until_can_resubmit;
    }

    public static function user_activity_fields(): array {
        return [
            'last_active' => now(),
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ];
    }

    public static function update_user_activity($user_id): void {
        DB::table('users')->where('id', $user_id)->update(self::user_activity_fields());
    }

    public static function refresh_user_score($user_id): void {
        DB::table('users')->where('id', $user_id)->update(['score' => self::user_score($user_id)]);
    }

    public static function save_profile_update(Model $profile): void {
        $profile->profile_vetted = null;
        $profile->updated_at = $profile->freshTimestamp();
        $profile->save();
    }

    public static function event_profile_query($user_id, Appearance $appearance) {
        return DB::table('event_profiles')
            ->where('user_id', $user_id)
            ->where('event_class', $appearance->value);
    }

    public static function event_profiles_for_appearances(array $appearances) {
        if (!$appearances) {
            return collect();
        }

        return DB::table('event_profiles')
            ->whereIntegerInRaw('user_id', array_keys($appearances))
            ->whereIn('event_class', array_unique(array_map(fn (Appearance $appearance) => $appearance->value, $appearances)))
            ->get(['user_id', 'event_class', 'name', 'number_photos'])
            ->keyBy(fn ($profile) => $profile->user_id . ':' . $profile->event_class);
    }

    public static function add_comment_author_display(array $comments, Appearance $appearance): void {
        $author_ids = array_column($comments, 'commenting_user_id');
        $event_profiles = self::event_profiles_for_appearances(array_fill_keys($author_ids, $appearance));

        foreach ($comments as $comment) {
            $author_id = $comment->commenting_user_id;
            $event_profile = $event_profiles->get($author_id . ':' . $appearance->value);
            $comment->author_display_name = $event_profile->name ?? $comment->name;
            $comment->author_photo_url = self::profile_thumbnail_url(
                $author_id, $comment->user_number_photos, $appearance, $event_profile->number_photos ?? null
            );
        }
    }

    public static function profile_thumbnail_url(?int $user_id, ?int $default_photo_count, ?Appearance $appearance, ?int $themed_photo_count): ?string {
        if ($user_id === null) {
            return null;
        }
        if ($appearance !== null && $themed_photo_count > 0) {
            return route('event-profile.photo', [
                'profile_id' => $user_id,
                'event_class' => $appearance->value,
                'photo_number' => 1,
            ], false);
        }
        return $default_photo_count > 0 ? "/profile-photo/$user_id/1" : null;
    }

    public static function profile_photo_path($user_id, $photo_number, ?Appearance $appearance = null) {
        $event_suffix = $appearance ? "-{$appearance->value}" : '';
        return base_path("profile-photos/image-$user_id$event_suffix-$photo_number.jpg");
    }

    public static function delete_user_photos($user_id) {
        $user_id = intval($user_id);
        // The wildcard includes default photos and every event photo set.
        $photo_paths = glob(self::profile_photo_path($user_id, '*')) ?: [];
        return self::delete_photo_files($user_id, $photo_paths, true);
    }

    public static function delete_profile_photo_set($user_id, ?Appearance $appearance) {
        $user_id = intval($user_id);
        $photo_paths = glob(self::profile_photo_path($user_id, '[0-9]*', $appearance)) ?: [];
        return self::delete_photo_files($user_id, $photo_paths, $appearance === null);
    }

    private static function delete_photo_files($user_id, array $photo_paths, bool $include_legacy) {
        if ($include_legacy) {
            $legacy_paths = glob(public_path("uploads/image-$user_id-*.jpg")) ?: [];
            $photo_paths = array_merge($photo_paths, $legacy_paths);
        }

        if ($photo_paths && !File::delete($photo_paths)) {
            Log::error('Could not delete every photo', ['user_id' => $user_id]);
            return false;
        }

        return true;
    }

    public static function already_matched_but_dont_know_it($user_id, $event_id) {
        $already_matched_but_dont_know_it = DB::select('select * from attending where event_id = ? and user_id_of_match = ?', [$event_id, $user_id]);
        return $already_matched_but_dont_know_it;
    }
}
