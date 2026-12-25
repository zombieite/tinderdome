        <h2 class="bright">Have you met these people?</h2>
        @foreach ($have_met_profiles as $profile)
            @include('user_block_maybe_comment', $profile)
        @endforeach
