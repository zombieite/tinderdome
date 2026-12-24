@extends('layouts.app', ['appearance_override' => $event_appearance])
@section('content')

<h1>Edit your {{ ucfirst($event_appearance->value) }} profile</h1>

@if (session('event_photo_notice'))
    <p>{{ session('event_photo_notice') }}</p>
@endif
<p><a href="{{ route('event-profile.photos', ['event_class' => $event_appearance->value]) }}">Manage {{ ucfirst($event_appearance->value) }} photos</a></p>
<p><a href="{{ url('/profile/edit') }}">Default profile and account settings</a></p>

@if (session('event_profile_saved'))
    <p>Event profile saved.</p>
@endif

@if ($errors->any())
    <ul class="bright">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<form method="POST" action="{{ route('event-profile.update', ['event_class' => $event_appearance->value]) }}">
    @csrf

    @php
        $name = old('name', $profile->name);
        $description = old('description', $profile->description);
        $how_to_find_me = old('how_to_find_me', $profile->how_to_find_me);
    @endphp

    <label for="name">Nickname</label>
    <input id="name" type="text" name="name" value="{{ is_string($name) ? $name : '' }}" maxlength="50" required>

    <p>
        <label for="description">Tell other users about yourself.</label>
        <textarea id="description" name="description" rows="10" maxlength="2000">{{ is_string($description) ? $description : '' }}</textarea>
    </p>

    <p>
        <label for="how_to_find_me">How to find me at the event (optional)</label>
        <input id="how_to_find_me" type="text" name="how_to_find_me" value="{{ is_string($how_to_find_me) ? $how_to_find_me : '' }}" maxlength="200" style="width:100%;">
    </p>

    <button type="submit" class="yesyes">Save event profile</button>
</form>

@endsection
