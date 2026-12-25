@extends('layouts.app')
@section('content')

@if ($replacement_available ?? false)
    <h2>Your {{ $bounty_hunt ? 'quarry' : 'match' }} for {{ $event }} is no longer available.</h2>
    @if ($can_request_replacement)
        @if ($bounty_hunt)
            <p><a class="bright" href="/hunt?event_id={{ $event_id }}">Choose a new quarry</a></p>
        @else
            <p><a class="bright" href="/match-me?event_id={{ $event_id }}">Request a new match</a></p>
        @endif
    @endif
@elseif ($quarry_replacement_denied ?? false)
    <h2>You can’t choose another quarry for {{ $event }}.</h2>
@elseif ($matches_done)
	@if ($deleted_match_or_match_said_no)
        @if ($bounty_hunt)
            <h2>Your quarry for {{ $event }} deleted their account.</h2>
        @else
            <h2>You were matched for {{ $event }}, but your match deleted their account.</h2>
        @endif
        @if ($logged_in_users_rating_of_this_user != -1)
            @include('rating_form_matched_to_deleted')
        @endif
	@else
        @if ($event)
    		<h2>We have not yet found you a match for {{ $event }}.</h2>
            <p>
                There are a few possible reasons for this.
                <ul>
                    <li>You already know too many of the people who are attending. We only match you with people you don't know.</li>
                    <li>You were too picky. If you want to be more likely to get a match, rate more profiles as Neutral rather than Blocked, and <a href="/profile/edit">edit your profile</a> to indicate that you are open to a random match.</li>
                    <li>Random chance did not favor you this time. Part of our matching algorithm is pure luck.</li>
                    <li>You signed up too late to be matched at this event.</li>
                    <li>You were matched to someone, but one of you dropped out before the event began.</li>
                </ul>
            </p>
            <h2><a class="bright" href="/">You can retry the matching algorithm in {{ $time_until_can_re_request_match }} minutes.</a></h2>
        @else
            <h2>Event not found.</h2>
        @endif
	@endif
@else
    @if ($event)
    	Matches have not been run yet for {{ $event }}. Check back a few days before the event.
    @else
        Event not found.
    @endif
@endif
@endsection
