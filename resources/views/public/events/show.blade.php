@extends('layouts.public')

@section('title', $event->title.' – UEC')

@section('content')
<div class="container uec-event-detail-page">
    <nav class="uec-event-breadcrumbs" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Home</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('events.index') }}">Explore Events</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">{{ $event->title }}</span>
    </nav>

    <article class="uec-event-detail-card">
        <div class="uec-event-detail-media">
            @if ($event->discovery_image_url)
                <img src="{{ $event->discovery_image_url }}" alt="{{ $event->discovery_image_alt }}">
            @else
                <div class="uec-event-image-fallback" role="img" aria-label="UEC event image placeholder">
                    <span class="uec-event-image-badge">UEC</span>
                    <span class="uec-event-image-line" aria-hidden="true"></span>
                    <span class="uec-event-image-caption" aria-hidden="true">UiTM Event Calendar</span>
                </div>
            @endif
        </div>

        <div class="uec-event-detail-content">
            <div class="uec-event-meta">
                <span>{{ $event->category?->name ?? 'Event' }}</span>
                <span aria-hidden="true">·</span>
                <span>{{ $event->branch?->state?->name ?? 'UiTM' }}</span>
                <span class="uec-event-visibility {{ $event->visibility === 'uitm_only' ? 'uec-event-visibility-uitm' : '' }}">
                    {{ $event->visibility === 'uitm_only' ? 'UiTM Only' : 'Public' }}
                </span>
            </div>

            <h1>{{ $event->title }}</h1>

            <div class="uec-event-detail-facts">
                <p><strong>Date and time</strong><time datetime="{{ $eventTimezone->toUtcIso8601($event->start_datetime) }}">{{ $eventTimezone->formatForUser($event->start_datetime, 'l, d F Y · g:i A') }}</time></p>
                <p><strong>Venue</strong><span>{{ $event->venue }}</span></p>
                @if ($event->campus)
                    <p><strong>Campus</strong><span>{{ $event->campus->name }}</span></p>
                @endif
            </div>

            <section class="uec-event-description-panel" aria-labelledby="event-description-heading">
                <h2 id="event-description-heading">About this event</h2>
                <p>{{ $event->description }}</p>
            </section>

            <section class="uec-event-registration-panel" aria-labelledby="event-registration-heading">
                <h2 id="event-registration-heading" class="h4">Event registration</h2>

                @if (session('registration_status'))
                    <div class="alert alert-success" role="status">{{ session('registration_status') }}</div>
                @elseif ($registrationAvailability['status'] === 'register_now')
                    @auth
                        @if ($errors->has('participant_name') || $errors->has('participant_email'))
                            <div class="alert alert-danger" role="alert">
                                @foreach ($errors->get('participant_name') as $message)<p class="mb-1">{{ $message }}</p>@endforeach
                                @foreach ($errors->get('participant_email') as $message)<p class="mb-1">{{ $message }}</p>@endforeach
                            </div>
                        @endif
                    @endauth
                    <p>Registration is open until
                        @if ($event->registration_deadline)
                            {{ $eventTimezone->formatForUser($event->registration_deadline, 'd M Y, g:i A') }} MYT.
                        @else
                            the event starts.
                        @endif
                    </p>
                    <form method="POST" action="{{ route('events.registrations.store', $event) }}" class="row g-3">
                        @csrf

                        @auth
                            <div class="col-12">
                                <p class="mb-1"><strong>{{ auth()->user()->name }}</strong> · {{ auth()->user()->email }}</p>
                                <p class="text-secondary small mb-0">Your verified account identity will be used for this registration.</p>
                                @if (auth()->user()->uitm_id)
                                    <p class="text-secondary small mb-0">UiTM ID: {{ auth()->user()->uitm_id }}</p>
                                @endif
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="participant-phone" class="form-label">Phone number</label>
                                <input id="participant-phone" name="participant_phone" type="tel" class="form-control @error('participant_phone') is-invalid @enderror" value="{{ old('participant_phone', auth()->user()->phone_number) }}" autocomplete="tel" maxlength="25" required aria-describedby="participant-phone-help @error('participant_phone')participant-phone-error @enderror" aria-invalid="{{ $errors->has('participant_phone') ? 'true' : 'false' }}">
                                <div id="participant-phone-help" class="form-text">Use 7–25 digits or common phone punctuation.</div>
                                @error('participant_phone')<div id="participant-phone-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="organization-faculty" class="form-label">Organization or faculty <span class="text-secondary">(optional)</span></label>
                                <input id="organization-faculty" name="organization_faculty" type="text" class="form-control @error('organization_faculty') is-invalid @enderror" value="{{ old('organization_faculty', $registrationAvailability['registration']?->organization_faculty) }}" maxlength="150" @error('organization_faculty')aria-describedby="organization-faculty-error" aria-invalid="true"@enderror>
                                @error('organization_faculty')<div id="organization-faculty-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @else
                            <div class="col-12 col-md-6">
                                <label for="participant-name" class="form-label">Full name</label>
                                <input id="participant-name" name="participant_name" type="text" class="form-control @error('participant_name') is-invalid @enderror" value="{{ old('participant_name') }}" autocomplete="name" minlength="2" maxlength="150" required @error('participant_name')aria-describedby="participant-name-error" aria-invalid="true"@enderror>
                                @error('participant_name')<div id="participant-name-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="participant-email" class="form-label">Email</label>
                                <input id="participant-email" name="participant_email" type="email" class="form-control @error('participant_email') is-invalid @enderror" value="{{ old('participant_email') }}" autocomplete="email" maxlength="150" required @error('participant_email')aria-describedby="participant-email-error" aria-invalid="true"@enderror>
                                @error('participant_email')<div id="participant-email-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="participant-phone" class="form-label">Phone number</label>
                                <input id="participant-phone" name="participant_phone" type="tel" class="form-control @error('participant_phone') is-invalid @enderror" value="{{ old('participant_phone') }}" autocomplete="tel" maxlength="25" required aria-describedby="participant-phone-help @error('participant_phone')participant-phone-error @enderror" aria-invalid="{{ $errors->has('participant_phone') ? 'true' : 'false' }}">
                                <div id="participant-phone-help" class="form-text">Use 7–25 digits or common phone punctuation.</div>
                                @error('participant_phone')<div id="participant-phone-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="organization-faculty" class="form-label">Organization or faculty <span class="text-secondary">(optional)</span></label>
                                <input id="organization-faculty" name="organization_faculty" type="text" class="form-control @error('organization_faculty') is-invalid @enderror" value="{{ old('organization_faculty') }}" maxlength="150" @error('organization_faculty')aria-describedby="organization-faculty-error" aria-invalid="true"@enderror>
                                @error('organization_faculty')<div id="organization-faculty-error" class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endauth

                        @error('event_registration')<div class="col-12"><p class="text-danger mb-0" role="alert">{{ $message }}</p></div>@enderror
                        <div class="col-12"><button type="submit" class="btn btn-uec-accent">Register Now</button></div>
                    </form>
                @elseif ($registrationAvailability['status'] === 'already_registered')
                    <p role="status">Already Registered · {{ str($registrationAvailability['registration']->status)->replace('_', ' ')->title() }}</p>
                    <a href="{{ route('registrations.index') }}" class="btn btn-uec-registration-secondary">View My Registrations</a>
                @elseif ($registrationAvailability['status'] === 'closed')
                    <p class="mb-0" role="status">Registration Closed</p>
                @elseif ($registrationAvailability['status'] === 'full')
                    <p class="mb-0" role="status">Event Full</p>
                @else
                    <p class="mb-0" role="status">Registration Unavailable</p>
                @endif
            </section>

            <a class="uec-event-detail-link" href="{{ route('events.index') }}">Back to events <span aria-hidden="true">→</span></a>
        </div>
    </article>
</div>
@endsection
