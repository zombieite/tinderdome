<?php

namespace App;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

enum Appearance: string
{
    case Wasteland = 'wasteland';
    case Neotropolis = 'neotropolis';
    case Corporate = 'corporate';

    public function strongApprovalLabel(): string
    {
        return match ($this) {
            self::Corporate => 'Heck yeah',
            self::Wasteland => 'Fuck yeah',
            self::Neotropolis => 'Zark yeah',
        };
    }

    public static function current(): self
    {
        return self::tryFrom(self::selectedEvent()->event_class ?? '') ?? self::Corporate;
    }

    public static function profileEditorAppearance(): ?self
    {
        return self::selectedEvent()?->signed_up ? self::current() : null;
    }

    public static function forSharedUpcomingEvent(int $viewer_id, int $profile_id): self
    {
        return self::forSharedUpcomingEvents($viewer_id, [$profile_id])[$profile_id] ?? self::current();
    }

    public static function forSharedUpcomingEvents(int $viewer_id, array $profile_ids): array
    {
        if (!$profile_ids) {
            return [];
        }

        $shared_events = DB::table('attending as viewer_signup')
            ->join('attending as profile_signup', 'profile_signup.event_id', '=', 'viewer_signup.event_id')
            ->join('event', 'event.event_id', '=', 'viewer_signup.event_id')
            ->where('viewer_signup.user_id', $viewer_id)
            ->whereIntegerInRaw('profile_signup.user_id', $profile_ids)
            ->whereRaw('event.event_date >= curdate()')
            ->orderBy('event.event_date')
            ->orderBy('event.event_id')
            ->get(['profile_signup.user_id', 'event.event_class']);

        $appearances = [];
        foreach ($shared_events as $event) {
            $appearances[$event->user_id] ??= self::tryFrom($event->event_class ?? '') ?? self::Corporate;
        }
        return $appearances;
    }

    private static function selectedEvent(): ?object
    {
        $attributes = request()->attributes;
        if ($attributes->has(self::class)) {
            return $attributes->get(self::class);
        }

        // A signup takes priority over public events, including for private events.
        $event = DB::selectOne('
            select event.event_class, (attending.event_id is not null) as signed_up
            from event
            left join attending on attending.event_id = event.event_id and attending.user_id = ?
            where event.event_date >= curdate()
                and (attending.event_id is not null or event.public = 1)
            order by signed_up desc, event.event_date, event.event_id
            limit 1
        ', [Auth::id()]);

        $attributes->set(self::class, $event);

        return $event;
    }
}
