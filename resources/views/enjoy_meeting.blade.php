        <h2><a href="/profile/compatible?" class="bright">Let us know if you'd enjoy meeting these users</a></h2>
        @foreach ($enjoy_meeting_profiles as $profile)
            @include('user_block_enjoy_meeting', ['profile' => $profile])
        @endforeach
