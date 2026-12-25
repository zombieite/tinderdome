<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Util;
use Log;

class EventController extends Controller
{
    public function create_event()
    {
        abort_unless(Util::is_site_owner(Auth::id()), 403);
        return $this->event_form();
    }

    public function edit_event($event_id, $event_name = null)
    {
        if (!preg_match('/^[0-9]+$/', $event_id)) {
            abort(404);
        }

        $event_result = DB::select('select * from event where event_id = ?', [$event_id]);
        if (!$event_result) {
            abort(404);
        }

        $event = $event_result[0];
        if ($event->created_by != Auth::id()) {
            abort(403);
        }

        return $this->event_form($event);
    }

    private function event_form($event = null)
    {
        $logged_in_user            = Auth::user();
        $logged_in_user_id         = Auth::id();
        $is_editing                = (bool) $event;

        $event_id        = $is_editing ? $event->event_id       : null;
        $event_class     = $is_editing ? $event->event_class    : $logged_in_user->name."'s events";
        $event_date      = $is_editing ? $event->event_date     : null;
        $event_name = $is_editing ? $event->event_name : null;
        $url             = $is_editing ? $event->url            : null;
        $description     = $is_editing ? $event->description    : null;
        $bounty_hunt     = $is_editing ? $event->bounty_hunt    : 0;

        if (request()->isMethod('post')) {
            $event_class = isset($_POST['event_class']) ? $_POST['event_class'] : null;
            $event_class = preg_replace('/[^\x20-\x7E]/', '', $event_class);

            $event_date = isset($_POST['event_date']) ? $_POST['event_date'] : null;
            if (preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $event_date)) {
                // All good
            } else {
                die("Event date must be of the form 'YYYY-MM-DD', not '$event_date'");
            }

            $event_name = isset($_POST['event_name']) ? $_POST['event_name'] : null;
            $event_name = preg_replace('/[^\x20-\x7E]/', '', $event_name);

            $url = null;
            if (isset($_POST['url']) && $_POST['url']) {
                $url = $_POST['url'];
                if (preg_match('/^https?:\/\//', $url)) {
                    // All good
                } else {
                    die("URL must be a URL like http:// or https://, not '$url'");
                }
            }

            $description = null;
            if (isset($_POST['description']) && $_POST['description']) {
                $description = $_POST['description'];
                $description = preg_replace('/[^\x20-\x7E]/', '', $description);
                if (strlen($description) > 2000) {
                    $description = substr($description, 0, 2000);
                }
            }

            $bounty_hunt = isset($_POST['bounty_hunt']) && $_POST['bounty_hunt'] ? 1 : 0;

            if ($event_class && $event_date && $event_name) {
                if ($is_editing) {
                    DB::update('
                        update event
                        set event_class = ?, event_date = ?, event_name = ?, url = ?, description = ?, bounty_hunt = ?
                        where event_id = ? and created_by = ?
                    ', [$event_class, $event_date, $event_name, $url, $description, $bounty_hunt, $event_id, $logged_in_user_id]);
                } else {
                    $event_id = DB::table('event')->insertGetId([
                        'event_class'     => $event_class,
                        'event_date'      => $event_date,
                        'event_name' => $event_name,
                        'url'             => $url,
                        'description'     => $description,
                        'created_by'      => $logged_in_user_id,
                        'bounty_hunt'     => $bounty_hunt,
                    ], 'event_id');
                }
                $event_name_with_hyphens = preg_replace('/\s/', '-', $event_name);
                return redirect("/event/$event_id/$event_name_with_hyphens");
            }
        }

        return view('create_event', [
            'is_editing'                                 => $is_editing,
            'event_class'                                => $event_class,
            'event_date'                                 => $event_date,
            'event_name'                            => $event_name,
            'url'                                        => $url,
            'description'                                => $description,
            'bounty_hunt'                                => $bounty_hunt,
        ]);
    }

    public function event($event_id)
    {
        abort_unless(preg_match('/^[0-9]+$/', $event_id), 404);
        $user_id = Auth::id();
        $event = DB::selectOne('
            select
                event.event_id, event.event_name, event.event_date, event.url, event.description, event.created_by,
                creator.name as created_by_name,
                attending.event_id as attending_event_id, attending.user_id_of_match,
                (event.event_date >= now() - interval 1 day
                    and event.event_date < now() + interval ? day) as signup_open
            from event
            left join users creator on creator.id = event.created_by
            left join attending on attending.event_id = event.event_id and attending.user_id = ?
            where event.event_id = ?
        ', [Util::max_event_days_away(), $user_id, $event_id]);
        abort_unless($event, 404);

        $event->event_name_hyphenated = preg_replace('/\s+/', '-', $event->event_name);
        $event->already_matched_but_dont_know_it = $user_id && $event->attending_event_id
            && Util::already_matched_but_dont_know_it($user_id, $event_id);

        return view('event', [
            'event' => $event,
            'logged_in_user_created_this_event' => $user_id !== null && $event->created_by == $user_id,
        ]);
    }
}
