@foreach ($leaderboard as $leader)
	<div class="centered_block">
		@if ($leader['number_photos'])
			@php
				$photo_url = Auth::check() ? "/profile-photo/{$leader['profile_id']}/1" : "/uploads/image-{$leader['profile_id']}-1.jpg";
			@endphp
			<a target="_blank" href="{{ $photo_url }}"><img src="{{ $photo_url }}" style="height:100px;"></a>
		@endif
		<br>
		@if ($leader['missions_completed'] > 0)
			{{ $titles[$leader['title_index']] }}
		@endif
		{{ $leader['wasteland_name'] }} &middot; {{ $leader['missions_completed'] }}
	</div>
@endforeach
