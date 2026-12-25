@extends('layouts.app', ['appearance_override' => $event_appearance])
@section('content')
@if ($event_appearance)
	<h1>Manage your {{ ucfirst($event_appearance->value) }} photos</h1>
	<p>Event-specific photos are optional. Your <a href="{{ url('/image/upload') }}">default profile photo</a> is the only required photo.</p>
	<p><a href="{{ route('event-profile.edit', ['event_class' => $event_appearance->value]) }}">Back to your {{ $event_appearance->name }} profile</a></p>
@endif
@if ($new_user && $number_photos > 0)
	<h2>Account created! You can upload more photos or <a class="bright" href="/">sign up for events on the home page</a>.</h2>
@endif
@if ($errors)
	<h2 class="bright">Error updating images: {!! $errors !!} Problems? You can also just email images to Firebird.</h2>
@endif

@for ($i = 1; $i <= $number_photos; $i++)
	<div class="centered_block">
		@php
			$photo_url = $event_appearance
				? route('event-profile.photo-preview', ['event_class' => $event_appearance->value, 'photo_number' => $i])
				: "/profile-photo/$profile_id/$i";
		@endphp
		<a target="_blank" href="{{ $photo_url }}"><img src="{{ $photo_url }}" alt="Image {{ $i }}" style="height:150px;"></a>
		<br>Image {{ $i }}
	</div>
@endfor

<form method="POST" action="" enctype="multipart/form-data">
	{{ csrf_field() }}
	<br>
	<label for="submit">
		@if ($number_photos > 0)
			@if ($number_photos === 1)
				You have uploaded 1 image. You can upload up to 5.
			@else
				@if ($number_photos === 5)
					You have uploaded the maximum number of images. You can replace them with new images if you like.
				@else
					You have uploaded {{ $number_photos }} images. You can upload up to 5.
				@endif
			@endif
		@else
			Upload an image. Your first image must be a picture of you, but you can wear a mask if you want to be mysterious.
		@endif
	</label>
	<br><br>
	Image files must be no more than {{ $max_filesize_mb }}MB and {{ number_format($max_image_dimension) }} pixels on either side.
	<br><br>
	@if ($number_photos == 0)
		<input type="hidden" name="imagenum" value="new">
	@else
		<select name="imagenum">
			@if ($number_photos < $max_photos)
				<option value="new">New image</option>
			@endif
			@for ($i = 1; $i <= $number_photos; $i++)
				<option value="{{ $i }}">Replace image {{ $i }}</option>
			@endfor
		</select>
		<br><br>
	@endif
	<input type="file" name="image" value="image" id="image">
	<br><br>
	<button id="submit" name="upload" value="1" type="submit" class="yesyes">
		Submit upload
	</button>
	<br><br>
	<div style="width:100%;text-align:right;">
		<button id="submit" name="delete" value="1" type="submit" class="no">
			{{ $event_appearance ? 'Delete all ' . ucfirst($event_appearance->value) . ' photos' : 'Delete all images' }}
		</button>
	</div>
</form>
@if (!$event_appearance && $number_photos > 0)
	<a href="/profile/{{ $profile_id }}">View my profile page</a>
@endif

@endsection
