<?php

namespace App;

enum Appearance: string
{
    case Wasteland = 'wasteland';
    case Neotropolis = 'neotropolis';
    case Corporate = 'corporate';

    public static function current(): self
    {
        $setting = env('APPEARANCE');

        return (is_string($setting) ? self::tryFrom($setting) : null) ?? self::Corporate;
    }
}
