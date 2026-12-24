@if ($height < 60)
    Under 5 feet
@elseif ($height > 72)
    Over 6 feet
@else
    {{ intdiv((int) $height, 12) }}&apos;{{ $height % 12 }}&quot;
@endif
