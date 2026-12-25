@extends('layouts.app')
@section('content')

@if ($is_my_match and $choice !== 0 and $choice !== -1)
    @include('profile_is_an_unfound_match', [])
@elseif (!$is_me && !\App\Util::is_site_owner($profile_id))
    @include('not_match_but_needs_rating_form', [])
@endif

@if ($recently_updated_users)
    <br><a href="/profile/{{ $recently_updated_users[0]->id }}/{{ $recently_updated_users[0]->wasteland_name_hyphenated }}?review=1" class="bright">Review another recently-updated profile</a>
@endif

@include('profile_name_section', [])

@if ($missions_completed)
    <span class="labelclass">Missions completed:</span> {{ $missions_completed }}<br>
@endif

@if ($share_info)
	<h3><a href="mailto:{{ $share_info }}" class="bright">{{ $share_info }}</a></h3>
@endif

@if ($events)
    @foreach ($events as $event)
        <h3>Attending {{ $event->event_long_name }}</h3>
    @endforeach
@endif

@if ($gender)
    <span class="labelclass">Gender:</span> {{ $gender === 'M' ? 'Man' : ($gender === 'W' ? 'Woman' : 'Other') }}<br>
@endif
@if ($birth_year)
    <span class="labelclass">Birth decade:</span>
    {{ (int) $birth_year === 1959 ? 'Before 1960' : intdiv((int) $birth_year, 10) * 10 . 's' }}<br>
@endif
@if ($height)
    <span class="labelclass">Height:</span> @include('height')<br>
@endif

@if ($description)
	<div class="profile_search_block">{!! nl2br(e($description)) !!}</div>
@endif

@if ($show_how_to_find_me)
	<br><br>
	@if (\App\Util::is_site_owner($profile_id))
	@else
        @if (!$is_me && $how_to_find_me && !$bounty_hunt)
    		<span class="labelclass">Do not share screenshots of this page. This information is confidential.</span>
        @endif
	@endif
	@if ($how_to_find_me && !$bounty_hunt)
		<span class="labelclass">How to find {{ $wasteland_name }}:</span><br><div class="profile_search_block"><span class="bright">{{ $how_to_find_me }}</span></div><br><br>
	@endif
@endif

<br><br>
@for ($i = 1; $i <= $number_photos; $i++)
	@php
		$photo_url = $photo_appearance
			? route('event-profile.photo', ['profile_id' => $profile_id, 'event_class' => $photo_appearance->value, 'photo_number' => $i], false)
			: "/profile-photo/$profile_id/$i";
		$photo_url .= $image_query_string;
	@endphp
	<a target="_blank" href="{{ $photo_url }}"><img src="{{ $photo_url }}" style="max-width:100%;"></a>
@endfor

@if ($default_profile_url)
    <p><a href="{{ $default_profile_url }}">Show this person's default profile</a></p>
@endif

@if ($we_know_each_other)
    <br><br>@include('comment_form', ['action' => '/profile/comment', 'user_id_to_rate' => $unchosen_user_id])
@endif

@if ($comments)
    @include('profile_comments', [])
@endif

@if ($logged_in_user && \App\Util::is_site_owner($logged_in_user->id))
    @include('admin_password_reset', [])
@endif

@endsection
