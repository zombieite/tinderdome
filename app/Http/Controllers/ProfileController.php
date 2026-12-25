<?php

namespace App\Http\Controllers;

use App\Appearance;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\User;
use App\Util;
use Log;

class ProfileController extends Controller
{
    public function showById($profile_id)
    {
        return $this->show($profile_id);
    }

    private function show($profile_id, ?Appearance $appearance = null, $unchosen_user = null, $count_left = null, ?string $match_event_id = null)
    {
        $profile = null;
        if ($unchosen_user) {
            $profile    = $unchosen_user;
            $profile_id = $profile->id;
        } else {
            $profile = \App\User::find( $profile_id );
        }

        if (!$profile) {
            abort(404);
        }

        $logged_in_user          = Auth::user();
        $logged_in_user_id       = Auth::id();

        if (\App\Util::is_site_owner($logged_in_user_id) && isset($_GET['masquerade'])) {
            $logged_in_user_id = $_GET['masquerade']+0;
            Log::debug("Masquerading as $logged_in_user_id");
        }

        $visibility = Util::profile_visibility($profile_id, $logged_in_user, $logged_in_user_id);
        if ($visibility === 'upload_required') {
            return redirect('/image/upload');
        }
        if ($visibility !== 'visible') {
            abort(404);
        }

        $match                           = null;
        $is_me                           = false;
        $image_query_string              = '';
        $user_count                      = 0;
        $nos_left                        = 0;
        $nos_used                        = 0;
        $popularity                      = 0;
        $choice                          = null;
        $share_info                      = null;
        $we_know_each_other              = false;
        $comments                        = [];
        $is_my_match                     = null;
        $ok_to_mark_user_found           = null;
        $event_name                 = null;
        $match_knows_you_are_their_match = null;
        $recently_updated_users          = [];
        $bounty_hunt                     = null;
        $count_with_same_name            = 0;

        // If we have a logged in user (not someone looking at Firebird's profile)
        if ($logged_in_user_id && $logged_in_user) {
            if (\App\Util::is_site_owner($logged_in_user_id)) {
                DB::update('update users set profile_vetted = ? where id = ?', [$logged_in_user_id, $profile_id]);
            }

            // Mark the profile as seen and reviewed, by updating the choice's updated time
            DB::update('update choose set updated_at = now() where chooser_id = ? and chosen_id = ?', [$logged_in_user_id, $profile_id]);

            // If we're reviewing this profile because it's changed recently and we haven't seen those changes yet
            if (isset($_GET['review'])) {
                // See if there are more users to review, so we can link to them
                $recently_updated_users = \App\Util::recently_updated_users( $logged_in_user_id, 1 );
            }


            $choice_result = DB::select('select choice from choose where chooser_id = ? and chosen_id = ?', [$logged_in_user_id, $profile_id]);
            if ($choice_result) {
                $choice = array_shift($choice_result)->choice;
            }

            // Without an explicit event, show the next shared hunt or the most recent past one.
            $match = DB::selectOne('
                select
                    event.event_id,
                    event.event_class,
                    event_name,
                    bounty_hunt,
                    1 ok_to_mark_user_found
                from
                    attending
                    join event on attending.event_id = event.event_id
                where
                    user_id = ?
                    and user_id_of_match = ?
                    and (? is null or attending.event_id = ?)
                order by
                    (event.event_date < curdate()),
                    case when event.event_date >= curdate() then event.event_date end asc,
                    event.event_date desc,
                    event.event_id
                limit 1
            ', [$logged_in_user_id, $profile_id, $match_event_id, $match_event_id]);
            if ($match) {
                $event_name                        = $match->event_name;
                $bounty_hunt                            = $match->bounty_hunt;
                $is_my_match                            = true;
                $ok_to_mark_user_found                  = $match->ok_to_mark_user_found;

                // This tells our match that we have logged in and looked at their profile and realized they are our match
                DB::update('update attending set match_requested = now() where user_id = ? and user_id_of_match = ? and event_id = ? and match_requested is null', [$logged_in_user_id, $profile_id, $match->event_id]);

                // This checks to see if they have logged in to check that we are their match
                $match_knows_you_are_their_match        = DB::select('
                    select
                        *
                    from
                        attending
                    where
                        user_id = ?
                        and user_id_of_match = ?
                        and event_id = ?
                        and match_requested is not null
                ', [$profile_id, $logged_in_user_id, $match->event_id]);
            }

            // Find number of No's left
            $nos_left = \App\Util::nos_left_for_user( $logged_in_user_id );
            //Log::debug("'$nos_left' no's left");

            // Figure out if user is looking at their own profile (hide buttons in that case)
            if ($logged_in_user_id == $profile_id) {
                $is_me = true;
                $image_query_string = '?t=' . time();
            }

            // Figure out if we should share this user's email with a mutual favorite
            if ($logged_in_user->share_info_with_favorites) { // The logged in user must share info to be able to see others' shared info
                // Figure out if the logged in user and the profile being viewed are mutual favorites
                if ($choice == 3) {
                    $this_profile_likes_logged_in_user = DB::select('select * from choose where chooser_id=? and chosen_id=? and choice=3', [$profile_id, $logged_in_user_id]);
                    if ($this_profile_likes_logged_in_user) {
                        $this_profile_ok_sharing_info = DB::select('select share_info_with_favorites from users where id=? and share_info_with_favorites', [$profile_id]);
                        if ($this_profile_ok_sharing_info) {
                            $share_info = $profile->email;
                        }
                    }
                }
            }

            // If the logged in user knows this user, and vice versa, show comment option
            $we_know_each_other = DB::select('select * from choose c1 join choose c2 on (c1.chosen_id=c2.chooser_id and c1.chooser_id=c2.chosen_id) where c1.chooser_id=? and c1.chosen_id=? and c1.choice=-1 and c2.choice=-1', [$logged_in_user_id, $profile_id]);
            if (\App\Util::is_site_owner($profile_id) || \App\Util::is_site_owner($logged_in_user_id) || ($profile_id == $logged_in_user_id)) {
                $we_know_each_other = 1;
            }

            // Get the comments that are approved and that are from people we know and that we can show this logged in user
            $comments = DB::select('
                select
                    comment.comment_id,
                    comment.comment_content,
                    comment.created_at,
                    comment.number_photos comment_number_photos,
                    comment.commenting_user_id,
                    comment.approved,
                    users.id,
                    users.name,
                    users.number_photos user_number_photos
                from
                    comment
                    join users on commenting_user_id=users.id
                    left join choose on (commenting_user_id=choose.chooser_id and choose.chosen_id=?)
                where
                    commented_on_user_id=?
                    and (choose.choice<>0 or choose.choice is null)
                order by
                    comment.created_at desc
                ', [$logged_in_user_id, $profile_id]
            );
        }

        $use_match_appearance = $appearance === null && $match !== null;
        $appearance ??= $use_match_appearance
            ? (Appearance::tryFrom($match->event_class ?? '') ?? Appearance::Corporate)
            : Appearance::current();
        Util::add_comment_author_display($comments, $appearance);
        $themed_profile_name = $logged_in_user
            ? Util::event_profile_query($logged_in_user->id, $appearance)->value('name')
            : null;
        $viewer_display_name = $themed_profile_name ?? $logged_in_user?->name;
        $show_default_profile = request()->query('default_profile') === '1';
        $event_profile = $show_default_profile ? null : Util::event_profile_query($profile->id, $appearance)
            ->first(['name', 'description', 'how_to_find_me', 'number_photos']);
        $photo_appearance = ($event_profile->number_photos ?? 0) > 0 ? $appearance : null;
        $wasteland_name = $event_profile->name ?? $profile->name;

        if ($match && ($use_match_appearance || $match_event_id !== null)) {
            $same_name_query = DB::table('attending')
                ->join('users', 'users.id', '=', 'attending.user_id')
                ->where('attending.event_id', $match->event_id)
                ->where('users.id', '!=', $profile_id);
            if ($show_default_profile) {
                $same_name_query->where('users.name', $wasteland_name);
            } else {
                $same_name_query->leftJoin('event_profiles', function ($join) use ($appearance) {
                    $join->on('event_profiles.user_id', '=', 'users.id')
                        ->where('event_profiles.event_class', $appearance->value);
                })->whereRaw('coalesce(event_profiles.name, convert(users.name using utf8mb4) collate utf8mb4_unicode_ci) = ?', [$wasteland_name]);
            }
            $count_with_same_name = $same_name_query->count();
        }

        $show_how_to_find_me                = ($is_my_match) || \App\Util::is_site_owner($profile_id) || \App\Util::is_site_owner($logged_in_user_id);
        $gender                             = $profile->gender;
        $gender_of_match                    = $profile->gender_of_match;
        $gender_of_match_2                  = $profile->gender_of_match_2;
        $title_index                        = isset($profile->title_index) ? $profile->title_index : 0;
        $height                             = $profile->height;
        $birth_year                         = $profile->birth_year;
        $description                        = $event_profile->description ?? $profile->description;
        $how_to_find_me                     = $event_profile->how_to_find_me ?? $profile->how_to_find_me;
        $number_photos                      = $photo_appearance ? $event_profile->number_photos : $profile->number_photos;
        $hoping_to_find_friend              = true;
        $hoping_to_find_love                = $profile->hoping_to_find_love;
        $hoping_to_find_enemy               = $profile->hoping_to_find_enemy;
        $unchosen_user_id                   = $profile_id;
        $missions_completed                 = \App\Util::missions_completed( $profile_id );
        $titles                             = \App\Util::titles();
        $events                             = \App\Util::events_user_is_attending( $profile_id );
        $video_id                           = $profile->video_id;

        return view('profile', [
            'themed_profile_name'                => $themed_profile_name,
            'viewer_display_name'                => $viewer_display_name,
            'default_profile_url'                => $event_profile ? request()->fullUrlWithQuery(['default_profile' => '1']) : null,
            'appearance_override'                => $appearance,
            'profile_id'                         => $profile_id,
            'wasteland_name'                     => $wasteland_name,
            'gender'                             => $gender,
            'gender_of_match'                    => $gender_of_match,
            'gender_of_match_2'                  => $gender_of_match_2,
            'height'                             => $height,
            'birth_year'                         => $birth_year,
            'description'                        => $description,
            'how_to_find_me'                     => $how_to_find_me,
            'show_how_to_find_me'                => $show_how_to_find_me,
            'number_photos'                      => $number_photos,
            'photo_appearance'                   => $photo_appearance,
            'hoping_to_find_friend'              => $hoping_to_find_friend,
            'hoping_to_find_love'                => $hoping_to_find_love,
            'hoping_to_find_enemy'               => $hoping_to_find_enemy,
            'unchosen_user_id'                   => $unchosen_user_id,
            'count_left'                         => $count_left,
            'is_my_match'                        => $is_my_match,
            'is_me'                              => $is_me,
            'choice'                             => $choice,
            'nos_left'                           => $nos_left,
            'logged_in_user'                     => $logged_in_user,
            'missions_completed'                 => $missions_completed,
            'titles'                             => $titles,
            'title_index'                        => $title_index,
            'share_info'                         => $share_info,
            'image_query_string'                 => $image_query_string,
            'count_with_same_name'               => $count_with_same_name,
            'we_know_each_other'                 => $we_know_each_other,
            'comments'                           => $comments,
            'events'                             => $events,
            'event_name'                    => $event_name,
            'ok_to_mark_user_found'              => $ok_to_mark_user_found,
            'match_knows_you_are_their_match'    => $match_knows_you_are_their_match,
            'recently_updated_users'             => $recently_updated_users,
            'video_id'                           => $video_id,
            'ok_to_mark_user_found'              => $ok_to_mark_user_found,
            'bounty_hunt'                        => $bounty_hunt,
        ]);
    }

    public function editEventProfile(Request $request, string $event_class)
    {
        $appearance = Appearance::tryFrom($event_class);
        abort_if($appearance === null, 404);

        $user = $request->user();
        $profile = Util::event_profile_query($user->id, $appearance)
            ->first(['name', 'description', 'how_to_find_me']);

        return view('edit_event_profile', [
            'event_appearance' => $appearance,
            'profile' => $profile ?? $user,
        ]);
    }

    public function updateEventProfile(Request $request, string $event_class)
    {
        $appearance = Appearance::tryFrom($event_class);
        abort_if($appearance === null, 404);

        $user = $request->user();
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
            'how_to_find_me' => ['nullable', 'string', 'max:200'],
        ]);

        if (Util::is_firebird_name_reserved_for($fields['name'], $user->id)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'name' => Util::RESERVED_FIREBIRD_NAME_MESSAGE,
            ]);
        }

        DB::transaction(function () use ($user, $appearance, $fields) {
            $profile = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            DB::table('event_profiles')->upsert([
                'user_id' => $user->id,
                'event_class' => $appearance->value,
                'name' => $fields['name'],
                'description' => $fields['description'] ?? '',
                'how_to_find_me' => $fields['how_to_find_me'] ?? '',
            ], ['user_id', 'event_class'], ['name', 'description', 'how_to_find_me']);
            Util::save_profile_update($profile);
        });

        return redirect()->route('event-profile.edit', ['event_class' => $appearance->value])
            ->with('event_profile_saved', true);
    }

    public function edit()
    {
        $profile = Auth::user();
        if ($profile) {
            // All good
        } else {
            abort(403);
        }

        $update_errors                   = '';
        $email                           = $profile->email;
        $share_info_with_favorites       = $profile->share_info_with_favorites;
        $wasteland_name                  = $profile->name;
        $profile_id                      = $profile->id;
        $gender                          = $profile->gender;
        $gender_of_match                 = $profile->gender_of_match;
        $gender_of_match_2               = $profile->gender_of_match_2;
        $title_index                     = $profile->title_index;
        $height                          = $profile->height;
        $birth_year                      = $profile->birth_year;
        $description                     = $profile->description;
        $how_to_find_me                  = $profile->how_to_find_me;
        $number_photos                   = $profile->number_photos;
        $random_ok                       = $profile->random_ok;
        $hoping_to_find_friend           = true;
        $hoping_to_find_love             = $profile->hoping_to_find_love;
        $hoping_to_find_enemy            = $profile->hoping_to_find_enemy;
        $titles                          = \App\Util::titles();
        $video_id                        = $profile->video_id;
        $missions_completed              = \App\Util::missions_completed( $profile_id );
        $max_title                       = $missions_completed;
        if ($max_title >= count($titles)) { $max_title = count($titles) - 1; } 
        return view('auth/register', [
            'event_profile_appearances'  => $this->savedEventProfileAppearances($profile_id),
            'email'                      => $email,
            'share_info_with_favorites'  => $share_info_with_favorites,
            'wasteland_name'             => $wasteland_name,
            'profile_id'                 => $profile_id,
            'gender'                     => $gender,
            'gender_of_match'            => $gender_of_match,
            'gender_of_match_2'          => $gender_of_match_2,
            'height'                     => $height,
            'birth_year'                 => $birth_year,
            'description'                => $description,
            'how_to_find_me'             => $how_to_find_me,
            'number_photos'              => $number_photos,
            'random_ok'                  => $random_ok,
            'hoping_to_find_friend'      => $hoping_to_find_friend,
            'hoping_to_find_love'        => $hoping_to_find_love,
            'hoping_to_find_enemy'       => $hoping_to_find_enemy,
            'update_errors'              => $update_errors,
            'title_index'                => $title_index,
            'titles'                     => $titles,
            'max_title'                  => $max_title,
            'video_id'                   => $video_id,
        ]);
    }

    public function update()
    {
        $profile    = Auth::user();
        $profile_id = Auth::id();
        if ($profile) {
            // All good
        } else {
            abort(403);
        }

        $titles                    = \App\Util::titles();
        $update_errors             = '';

        $missions_completed        = \App\Util::missions_completed( $profile_id );

        $title_index               = isset($_POST['title_index']) ? $_POST['title_index'] : null;
        if ($title_index > $missions_completed) {
            $update_errors = 'Illegal title choice';
        }

        $profile_data = request()->validate([
            'name'           => ['required', 'string', 'max:50'],
            'email'          => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($profile_id)],
            'password'       => ['nullable', 'string', 'min:6', 'confirmed'],
            'description'    => ['nullable', 'string', 'max:2000'],
            'how_to_find_me' => ['nullable', 'string', 'max:200'],
        ]);

        $email                     = $profile_data['email'];
        $number_photos             = $profile->number_photos;
        $wasteland_name            = preg_replace('/[^\x20-\x7E]/', '', trim($profile_data['name']));
        $password                  = $profile_data['password'] ?? '';
        $gender                    = isset($_POST['gender'])            ? $_POST['gender']             : '';
        $gender_of_match           = isset($_POST['gender_of_match'])   ? $_POST['gender_of_match']    : '';
        $gender_of_match_2         = isset($_POST['gender_of_match_2']) ? $_POST['gender_of_match_2']  : '';
        $height                    = isset($_POST['height'])            ? intval($_POST['height'])     : null;
        $birth_year                = isset($_POST['birth_year'])        ? intval($_POST['birth_year']) : null;
        $description               = $profile_data['description'] ?? '';
        $how_to_find_me            = $profile_data['how_to_find_me'] ?? '';
        $share_info_with_favorites = isset($_POST['share_info_with_favorites']);
        $random_ok                 = isset($_POST['random_ok']);
        $hoping_to_find_friend     = true;
        $hoping_to_find_love       = isset($_POST['hoping_to_find_love']);
        $hoping_to_find_enemy      = \App\Appearance::current() === \App\Appearance::Wasteland
            ? isset($_POST['hoping_to_find_enemy'])
            : $profile->hoping_to_find_enemy;

        $video_id                  = isset($_POST['video_id'])          ? $_POST['video_id'] : null;
        $matches                   = [];
        if (preg_match('/v=([a-zA-Z0-9_-]+)/', $video_id, $matches)) {
            $video_id = $matches[1];
        } else if (preg_match('/youtu\.be\/([a-zA-Z0-9_-]+)/', $video_id, $matches)) {
            $video_id = $matches[1];
        } else if (preg_match('/^[a-zA-Z0-9_-]+$/', $video_id)) {
            // Video id is already extracted from the link, leave as-is
        } else {
            $video_id = '';
        }

        if (Util::is_firebird_name_reserved_for($wasteland_name, $profile_id)) {
            $update_errors = trim($update_errors . ' ' . Util::RESERVED_FIREBIRD_NAME_MESSAGE);
        }

        if ($update_errors) {
            // Don't update
        } else {
            if (strlen($password) > 0) {
                $profile->password = bcrypt($password);
            }

            $profile->name                      = $wasteland_name;
            $profile->email                     = $email;
            $profile->share_info_with_favorites = $share_info_with_favorites;
            $profile->gender                    = $gender;
            $profile->gender_of_match           = $gender_of_match;
            $profile->gender_of_match_2         = $gender_of_match_2;
            $profile->title_index               = $title_index;
            $profile->height                    = $height;
            $profile->birth_year                = $birth_year;
            $profile->description               = $description;
            $profile->how_to_find_me            = $how_to_find_me;
            $profile->random_ok                 = $random_ok;
            $profile->hoping_to_find_friend     = true;
            $profile->hoping_to_find_love       = $hoping_to_find_love;
            $profile->hoping_to_find_enemy      = $hoping_to_find_enemy;
            $profile->video_id                  = $video_id;

            Util::save_profile_update($profile);
            Util::update_user_activity($profile_id);

            return redirect("/profile/$profile_id");
        }

        return view('auth/register', [
            'event_profile_appearances' => $this->savedEventProfileAppearances($profile_id),
            'email'                     => $email,
            'share_info_with_favorites' => $share_info_with_favorites,
            'wasteland_name'            => $wasteland_name,
            'profile_id'                => $profile_id,
            'gender'                    => $gender,
            'gender_of_match'           => $gender_of_match,
            'gender_of_match_2'         => $gender_of_match_2,
            'height'                    => $height,
            'birth_year'                => $birth_year,
            'description'               => $description,
            'how_to_find_me'            => $how_to_find_me,
            'number_photos'             => $number_photos,
            'random_ok'                 => $random_ok,
            'titles'                    => $titles,
            'title_index'               => $title_index,
            'missions_completed'        => $missions_completed,
            'hoping_to_find_friend'     => $hoping_to_find_friend,
            'hoping_to_find_love'       => $hoping_to_find_love,
            'hoping_to_find_enemy'      => $hoping_to_find_enemy,
            'update_errors'             => $update_errors,
            'video_id'                  => $video_id,
        ]);
    }

    private function savedEventProfileAppearances(int $user_id)
    {
        return DB::table('event_profiles')
            ->where('user_id', $user_id)
            ->orderBy('event_class')
            ->pluck('event_class')
            ->map(fn ($event_class) => Appearance::tryFrom($event_class))
            ->filter();
    }

    public function deleteConfirmation()
    {
        if (\App\Util::is_site_owner(Auth::id())) {
            return redirect('/profile/edit');
        }

        return view('delete_profile');
    }

    public function deleteAccount()
    {
        $profile_id = Auth::id();

        try {
            DB::transaction(function () use ($profile_id) {
                DB::delete('delete from users     where id = ?',         [$profile_id]);
                DB::delete('delete from attending where user_id = ?',    [$profile_id]);
                Util::release_matches_for_deleted_account($profile_id);
                DB::delete('delete from choose    where chooser_id = ?', [$profile_id]); // Don't delete chosen_id because we want to keep records of who met the deleted user
                DB::delete('delete from comment   where commenting_user_id = ? or commented_on_user_id = ?', [$profile_id, $profile_id]);
            }, 3);
        } catch (\Throwable $e) {
            Log::error('Could not delete account database records', [
                'user_id' => $profile_id,
                'error' => $e->getMessage(),
            ]);
            abort(500, 'Account deletion failed. Please email wastelandfirebird@gmail.com for help.');
        }

        \App\Util::delete_user_photos($profile_id);

        return redirect('/');
    }

    public function showFirebird()
    {
        return $this->show(Util::SITE_OWNER_USER_ID, Appearance::current());
    }

    public function match()
    {
        $user                   = Auth::user();
        $logged_in_user_id      = Auth::id();
        $event_id               = $_GET['event_id'] ?? '';
        $match_id               = null;

        if (\App\Util::is_site_owner($logged_in_user_id) && isset($_GET['masquerade'])) {
            $logged_in_user_id = $_GET['masquerade']+0;
            Log::debug("Masquerading as $logged_in_user_id");
        }

        if (preg_match('/^[0-9]+$/', $event_id)) {
            // All good
        } else {
            abort(403, 'Invalid event');
        }

        $deleted_match_or_match_said_no = false;
        $matches_done                   = DB::select('
            select * from attending join event on attending.event_id=event.event_id where attending.event_id = ?
        ', [$event_id]);

        $match_array = DB::select('
            select
                user_id,
                user_id_of_match,
                attending.rematch_eligible,
                event.event_name,
                event.event_class,
                event.bounty_hunt
            from
                attending
                join event on attending.event_id = event.event_id
            where
                attending.event_id = ?
                and user_id = ?
        ', [$event_id, $logged_in_user_id]);
        $match           = array_shift($match_array);
        $event_name = $match ? $match->event_name : '';
        $bounty_hunt = $match ? (bool) $match->bounty_hunt : false;
        $event_class = $match->event_class
            ?? DB::table('event')->where('event_id', $event_id)->value('event_class');
        $appearance = Appearance::tryFrom($event_class ?? '') ?? Appearance::Corporate;

        if ($match && (int) $match->rematch_eligible === 1 && !$match->user_id_of_match) {
            $signup_status = Util::upcoming_events_with_pretty_name_and_date_and_signup_status(
                $user, $event_id
            )[0] ?? null;
            return view('nomatch', [
                'appearance_override' => $appearance,
                'event_id' => $event_id,
                'event' => $event_name,
                'replacement_available' => true,
                'bounty_hunt' => $bounty_hunt,
                'can_request_replacement' => $user->number_photos && ($signup_status?->can_claim_match ?? false),
            ]);
        }

        if ($match && $match->user_id_of_match) {
            // All good
        } else {
            $time_until_can_re_request_match = ceil(\App\Util::time_until_can_re_request_match( $logged_in_user_id, $event_id ) / 60);
            return view('nomatch', [
                'appearance_override'             => $appearance,
                'matches_done'                    => $matches_done,
                'event'                           => $event_name,
                'event_id'                        => $event_id,
                'deleted_match_or_match_said_no'  => $deleted_match_or_match_said_no,
                'time_until_can_re_request_match' => $time_until_can_re_request_match,
                'bounty_hunt'                     => $bounty_hunt,
                'quarry_replacement_denied'       => $bounty_hunt && Util::rematch_denied($match->rematch_eligible ?? null),
            ]);
        }

        if ($match->user_id === $logged_in_user_id) {
            $match_id   = $match->user_id_of_match;
        } else {
            die("Could not look up match for user '$logged_in_user_id'");
        }

        $logged_in_users_rating_of_this_user = null;
        if ($match_id) {
            $logged_in_users_rating_result = DB::select('select choice from choose where chooser_id=? and chosen_id=?', [$logged_in_user_id, $match_id]);
            if ($logged_in_users_rating_result) {
                $logged_in_users_rating_of_this_user = $logged_in_users_rating_result[0]->choice;
            }
            $matched_user = DB::select('select * from users where id=?', [$match_id]);
            if ($matched_user) {
                $matched_users_current_choice = DB::select('select choice from choose where chooser_id=? and chosen_id=?', [$match_id, $logged_in_user_id]);
                if ($matched_users_current_choice) {
                    if ($matched_users_current_choice[0]->choice === 0) {
                        $deleted_match_or_match_said_no = true;
                    }
                }
            } else {
                $deleted_match_or_match_said_no = true;
            }
        } else {
            $deleted_match_or_match_said_no = true;
        }

        if ($deleted_match_or_match_said_no) {
            return view('nomatch', [
                'appearance_override'                => $appearance,
                'matches_done'                        => $matches_done,
                'event'                               => $event_name,
                'event_id'                            => $event_id,
                'deleted_match_or_match_said_no'      => $deleted_match_or_match_said_no,
                'user_id_of_match'                    => $match_id,
                'logged_in_users_rating_of_this_user' => $logged_in_users_rating_of_this_user,
                'bounty_hunt'                         => $bounty_hunt,
            ]);
        }

        return $this->show($match_id, $appearance, match_event_id: $event_id);
    }

    public function compatible()
    {
        $chooser_user                     = Auth::user();
        $chooser_user_id                  = Auth::id();

        if (!$chooser_user->number_photos) {
            return redirect('/');
        }

        if (isset($_POST['chosen'])) {
            \App\Util::rate_user($chooser_user_id, $_POST);
        }

        $unrated_users    = \App\Util::unrated_users( $chooser_user->id, $chooser_user->gender_of_match, $chooser_user->hoping_to_find_love, $chooser_user->share_info_with_favorites );
        $unrated_user     = array_shift($unrated_users);
        $count_left       = 0;
        foreach ($unrated_users as $user_to_count) {
            $count_left++;
        }

        if ($unrated_user) {
            $appearance = Appearance::forSharedUpcomingEvent($chooser_user_id, $unrated_user->id);
            return $this->show($unrated_user->id, $appearance, $unrated_user, $count_left);
        }

        return redirect('/');
    }

    public function resetPassword()
    {
        if (!\App\Util::is_site_owner(Auth::id())) {
            abort(403);
        }

        $user_id_to_reset = request()->validate([
            'user_id_to_reset' => ['required', 'integer', 'exists:users,id'],
        ])['user_id_to_reset'];
        $user = User::findOrFail($user_id_to_reset);

        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $temporary_password = '';
        for ($i = 0; $i < 8; $i++) {
            $temporary_password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        $user->password = bcrypt($temporary_password);
        Util::save_profile_update($user);

        return view('admin_password_reset_result', [
            'wasteland_name'    => $user->name,
            'temporary_password' => $temporary_password,
        ]);
    }


    public function comment()
    {
        $commenting_user_id     = Auth::id();
        $commented_upon_user_id = $_POST['commented_upon_user_id'];
        $comment                = request()->validate([
            'comment' => ['required', 'string', 'max:280'],
        ])['comment'];

        // If the logged in user knows this user, and vice versa, allow comment to be submitted for approval
        $we_know_each_other = DB::select('select * from choose c1 join choose c2 on (c1.chosen_id=c2.chooser_id and c1.chooser_id=c2.chosen_id) where c1.chooser_id=? and c1.chosen_id=? and c1.choice=-1 and c2.choice=-1', [$commenting_user_id, $commented_upon_user_id]);
        if ((\App\Util::is_site_owner($commented_upon_user_id) || \App\Util::is_site_owner($commenting_user_id)) || ($commented_upon_user_id == $commenting_user_id)) {
            $we_know_each_other = 1;
        }

        if ($comment && $we_know_each_other && preg_match('/^[0-9]+$/', $commented_upon_user_id)) {
            abort_unless(DB::table('users')->where('id', $commented_upon_user_id)->exists(), 404);
            DB::insert('insert into comment (commenting_user_id, commented_on_user_id, comment_content) values (?, ?, ?)', [$commenting_user_id, $commented_upon_user_id, $comment]);
            return redirect("/profile/$commented_upon_user_id");
        }

        return redirect('/');
    }

    public function deleteComment($comment_id)
    {
        $logged_in_user_id = Auth::id();
        $comments = DB::select('
            select commenting_user_id, commented_on_user_id
            from comment
            where comment_id = ?
        ', [$comment_id]);

        if (!$comments) {
            abort(404);
        }

        $comment = array_shift($comments);
        $can_delete_comment = $comment->commented_on_user_id == $logged_in_user_id
            || $comment->commenting_user_id == $logged_in_user_id;

        if (!$can_delete_comment) {
            abort(403);
        }

        // Keep the ownership check in the delete query as well as the authorization check above.
        DB::delete('
            delete from comment
            where comment_id = ?
            and (commented_on_user_id = ? or commenting_user_id = ?)
        ', [$comment_id, $logged_in_user_id, $logged_in_user_id]);

        return redirect()->back();
    }
}
