            <h2>Leave a comment for these users</h2>
            @foreach ($comment_profiles as $profile)
                @include('user_block_maybe_comment', $profile)
            @endforeach
