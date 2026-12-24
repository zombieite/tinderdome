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
        $attributes = request()->attributes;
        if ($attributes->has(self::class)) {
            return $attributes->get(self::class);
        }

        // A signup takes priority over public events, including for private events.
        $event = DB::selectOne('
            select event.event_class
            from event
            left join attending on attending.event_id = event.event_id and attending.user_id = ?
            where event.event_date >= curdate()
                and (attending.event_id is not null or event.public = 1)
            order by (attending.event_id is not null) desc, event.event_date, event.event_id
            limit 1
        ', [Auth::id()]);

        $appearance = self::tryFrom($event->event_class ?? '') ?? self::Corporate;
        $attributes->set(self::class, $appearance);

        return $appearance;
    }
}
