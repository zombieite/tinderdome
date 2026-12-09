<div class="centered_block">
    @if ($number_photos)
        <a href="/profile/{{ $user_id }}/{{ $wasteland_name_hyphenated }}"><img src="/profile-photo/{{ $user_id }}/1" style="height:100px;"></a>
        <br>
    @endif
    <a href="/profile/{{ $user_id }}/{{ $wasteland_name_hyphenated }}">{{ $name }}</a>
    @if (isset($bounty_hunt_event))
        hunted you at<br>
        {{ $bounty_hunt_event }}
    @endif
</div>
