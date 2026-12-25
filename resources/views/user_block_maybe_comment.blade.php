<div class="centered_block">
    @php ($profile_url = isset($wasteland_name_hyphenated) ? "/profile/$user_id/$wasteland_name_hyphenated" : "/profile/$user_id")
    @if ($number_photos)
        <a href="{{ $profile_url }}"><img src="{{ $photo_url ?? "/profile-photo/$user_id/1" }}" style="height:100px;"></a>
        <br>
    @endif
    <a href="{{ $profile_url }}">{{ $name }}</a>
    @if (isset($bounty_hunt_event))
        hunted you at<br>
        {{ $bounty_hunt_event }}
    @endif
</div>
