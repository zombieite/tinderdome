<div class="mission_match">
@if ($photo_url) <a href="{{ $url }}"><img src="{{ $photo_url }}" style="height:100px;"></a><br> @endif
Found
<a href="{{ $url }}">{{ $name }}</a>
<br>{{ $event_long_name }}
<br>
@if ($bounty_hunt) 
Bounty Hunt
@else
You Are Awaited
@endif
</div>
