@extends('layouts.public')

@section('title', 'Edit Registration – UEC')

@section('content')
<main class="container uec-management-surface uec-registration-page py-3 py-lg-4" style="max-width: 760px;">
    <a href="{{ route('registrations.index') }}" class="text-decoration-none">← Back to My Registrations</a>
    <header class="mt-3 mb-4">
        <p class="text-uppercase small fw-semibold text-secondary mb-1">Registration details</p>
        <h1 class="h2 mb-2">{{ $registration->event->title }}</h1>
        <p class="text-secondary mb-0">{{ $eventTimezone->formatForUser($registration->event->start_datetime, 'd M Y, g:i A') }} MYT</p>
    </header>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $message)
                <p class="mb-1">{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('registrations.update', $registration) }}" class="card p-3 p-lg-4">
        @csrf
        @method('PUT')
        <p><strong>{{ $registration->participant_name }}</strong><br>{{ $registration->participant_email }}</p>
        <p class="text-secondary small">Your name, verified email, participant type and UiTM ID are linked to your account and cannot be changed here.</p>

        <div class="mb-3">
            <label for="participant-phone" class="form-label">Phone number</label>
            <input id="participant-phone" name="participant_phone" type="tel" class="form-control @error('participant_phone') is-invalid @enderror" value="{{ old('participant_phone', $registration->participant_phone) }}" autocomplete="tel" maxlength="25" required>
            @error('participant_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="mb-3">
            <label for="organization-faculty" class="form-label">Organization or faculty <span class="text-secondary">(optional)</span></label>
            <input id="organization-faculty" name="organization_faculty" type="text" class="form-control @error('organization_faculty') is-invalid @enderror" value="{{ old('organization_faculty', $registration->organization_faculty) }}" maxlength="150">
            @error('organization_faculty')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-uec-accent align-self-start">Save Contact Details</button>
    </form>
</main>
@endsection
