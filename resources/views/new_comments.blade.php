    <h2 class="bright">You have new comments</h2>
    You can approve them or delete them. If you approve them they will appear on your profile.
    <ul class="nobullet">
    @foreach ($comments_to_approve as $comment)
        <li>
            <div class="profile_search_block ">
                <div style="display:inline-block;">
                    @if ($comment->author_photo_url)
                        <a href="/profile/{{ $comment->commenting_user_id }}/{{ $comment->commenting_user_wasteland_name_hyphenated }}"><img src="{{ $comment->author_photo_url }}" style="height:50px;"></a>
                    @endif
                </div>
                <div style="display:inline-block;">
                    <a href="/profile/{{ $comment->commenting_user_id }}/{{ $comment->commenting_user_wasteland_name_hyphenated }}">{{ $comment->author_display_name }}</a>:
                    {{ $comment->comment_content }}
                    <br>
                    <form action="/" method="POST">
                        {{ csrf_field() }}
                        <input type="hidden" name="comment_id" value="{{ $comment->comment_id }}">
                        <input type="submit" name="accept" class="yesyes" value="Approve">
                        <input type="submit" name="accept" class="no" value="Delete">
                    </form>
                </div>
            </div>
        </li>
    @endforeach
    </ul>
