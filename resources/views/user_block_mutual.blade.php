<div class="centered_block_bright">
    @if ($photo_url)
        <a href="/profile/{{ $user_id }}/{{ $wasteland_name_hyphenated }}"><img src="{{ $photo_url }}" style="height:100px;"></a>
        <br>
    @endif
    <a href="/profile/{{ $user_id }}/{{ $wasteland_name_hyphenated }}">{{ $name }}</a>
</div>
