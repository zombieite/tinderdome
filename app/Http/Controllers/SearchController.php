<?php

namespace App\Http\Controllers;

use App\Appearance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\User;
use App\Util;
use Image;
use File;
use Log;

class SearchController extends Controller
{
    public function search() {
        $logged_in_user_id                        = Auth::id();
        $logged_in_user                           = Auth::user();
        $titles                                   = \App\Util::titles();
        $show_heckyeses                           = false;
        $show_yeses                               = false;
        $show_neutrals                            = false;
        $show_nos                                 = false;
        $show_met                                 = false;
        $profiles                                 = [];
        $searched_for_users                       = [];
        $nos_left                                 = \App\Util::nos_left_for_user( $logged_in_user_id );
        $search_for_rating                        = null;

        if (!$logged_in_user->number_photos) {
             return redirect('/image/upload');
        }

        if (\App\Util::is_site_owner($logged_in_user_id) && isset($_GET['masquerade'])) {
            $logged_in_user_id = $_GET['masquerade']+0;
            Log::debug("Masquerading as $logged_in_user_id");
        }

        if (isset($_GET['show_heckyeses']) && $_GET['show_heckyeses']) {
            $show_heckyeses    = true;
            $search_for_rating = 3;
        }
        if (isset($_GET['show_yeses']) && $_GET['show_yeses']) {
            $show_yeses        = true;
            $search_for_rating = 2;
        }
        if (isset($_GET['show_neutrals']) && $_GET['show_neutrals']) {
            $show_neutrals     = true;
            $search_for_rating = 1;
        }
        if (isset($_GET['show_nos']) && $_GET['show_nos']) {
            $show_nos          = true;
            $search_for_rating = 0;
        }
        if (isset($_GET['show_met']) && $_GET['show_met']) {
            $show_met          = true;
            $search_for_rating = -1;
        }

        $appearance = Appearance::current();
        $searched_for_users = DB::select("
            select
                users.id,
                users.name,
                users.gender,
                users.height,
                users.birth_year,
                users.description,
                users.title_index,
                users.number_photos,
                event_profiles.name as themed_name,
                event_profiles.number_photos as themed_number_photos,
                users.hoping_to_find_love,
                users.share_info_with_favorites,
                c1.choice logged_in_user_choice,
                c2.choice their_choice,
                attending.attending_id,
                if (event.event_date is not null and event.event_date < curdate(), 1, 0) ok_to_rate_user
            from
                users
                left join event_profiles on (event_profiles.user_id = users.id and event_profiles.event_class = ?)
                left join choose c1 on (c1.chooser_id = ? and c1.chosen_id = users.id and c1.choice is not null)
                left join choose c2 on (c2.chooser_id = users.id and c2.chosen_id = ?)
                left join attending on (attending.user_id = ? and attending.user_id_of_match = users.id)
                left join event on attending.event_id = event.event_id
            where
                users.id > ?
                and c1.choice = ?
                and
                (
                    c2.choice is null
                    or
                    c2.choice != 0
                )
            order by
                c1.choice desc,
                users.name
        ", [ $appearance->value, $logged_in_user_id, $logged_in_user_id, $logged_in_user_id, \App\Util::MAX_RESERVED_TEST_USER_ID, $search_for_rating ]);

        foreach ($searched_for_users as $profile) {
            $profile_id                = $profile->id;
            $wasteland_name            = $profile->themed_name ?? $profile->name;
            $gender                    = $profile->gender;
            $height                    = $profile->height;
            $birth_year                = $profile->birth_year;
            $title_index               = isset($profile->title_index) ? $profile->title_index : 0;
            $description               = $profile->description;
            $number_photos             = $profile->number_photos;
            $photo_url                 = null;
            if ($profile->themed_number_photos > 0) {
                $number_photos = $profile->themed_number_photos;
                $photo_url = route('event-profile.photo', [
                    'profile_id' => $profile_id,
                    'event_class' => $appearance->value,
                    'photo_number' => 1,
                ], false);
            }
            $logged_in_user_choice     = $profile->logged_in_user_choice;
            $their_choice              = $profile->their_choice;
            $ok_to_rate_user           = $profile->attending_id ? $profile->ok_to_rate_user : 1;
            $missions_completed        = \App\Util::missions_completed( $profile_id );
            $wasteland_name_hyphenated = preg_replace('/\s/', '-', $profile->name);

            $profile = [
                'profile_id'                => $profile_id,
                'wasteland_name'            => $wasteland_name,
                'wasteland_name_hyphenated' => $wasteland_name_hyphenated,
                'gender'                    => $gender,
                'height'                    => $height,
                'title_index'               => $title_index,
                'birth_year'                => $birth_year,
                'description'               => $description,
                'number_photos'             => $number_photos,
                'photo_url'                 => $photo_url,
                'logged_in_user_choice'     => $logged_in_user_choice,
                'their_choice'              => $their_choice,
                'logged_in_user_choice'     => $logged_in_user_choice,
                'missions_completed'        => $missions_completed,
                'ok_to_rate_user'           => $ok_to_rate_user,
                'ok_to_hunt_user'           => 0,
            ];
            array_push($profiles, $profile);
        }

        $profiles_found_count = count($profiles);
        //Log::debug("Found $profiles_found_count profiles");

        return view('search', [
            'appearance_override'          => $appearance,
            'profiles'                      => $profiles,
            'nos_left'                      => $nos_left,
            'logged_in_user_id'             => $logged_in_user_id,
            'show_heckyeses'                => $show_heckyeses,
            'show_yeses'                    => $show_yeses,
            'show_neutrals'                 => $show_neutrals,
            'show_nos'                      => $show_nos,
            'show_met'                      => $show_met,
            'profiles_found_count'          => $profiles_found_count,
            'titles'                        => $titles,
        ]);
    }

    public function update_rating() {
        if (isset($_POST['chosen'])) {
            $chooser_user_id = Auth::id();
            if (isset($_POST['chosen'])) {
                \App\Util::rate_user($chooser_user_id, $_POST);
            }
        }
        return $this->search();
    }
}
