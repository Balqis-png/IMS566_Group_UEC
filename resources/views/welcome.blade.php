@extends('layouts.public')

@section('title', 'UEC – UiTM Event Calendar')

@section('content')
<div class="container">

    <!-- A. Hero Section -->
    <section class="uec-hero p-4 p-md-5 mb-5">
        <div class="uec-hero-glow"></div>
        <div class="row align-items-center position-relative">
            <div class="col-lg-8">
                <span class="badge rounded-pill mb-3 px-3 py-2" style="background-color: var(--uec-accent); color: #18181B; font-weight: 700;">
                    13 UiTM State Branches • Centralized
                </span>
                <h1 class="display-5 fw-extrabold mb-3" style="font-weight: 800; letter-spacing: -0.03em;">
                    Discover every campus vibe, concert & event in one place.
                </h1>
                <p class="lead mb-4" style="color: #D4D4D8;">
                    Explore public & UiTM-exclusive events across Malaysia. Stay updated, save dates, and never miss a moment.
                </p>

                <!-- Search Bar -->
                <form action="{{ url('/events') }}" method="GET" class="bg-white p-2 rounded-pill d-flex flex-column flex-sm-row gap-2 shadow-sm">
                    <input type="text" name="q" class="form-control border-0 rounded-pill px-3" placeholder="Search events, concerts, workshops..." aria-label="Search events">
                    <button type="submit" class="btn btn-uec-accent px-4 flex-shrink-0">Search</button>
                </form>
            </div>
        </div>
    </section>

    <!-- B. Featured Events -->
    <section class="mb-5">
        <div class="d-flex align-items-end justify-content-between mb-3">
            <div>
                <h2 class="h4 fw-bold mb-1">Featured Events</h2>
                <p class="small mb-0" style="color: var(--uec-muted);">Don't miss the biggest highlights happening soon.</p>
            </div>
            <a href="{{ url('/events') }}" class="text-decoration-none fw-semibold small" style="color: var(--uec-text);">View all →</a>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="uec-card overflow-hidden h-100 d-flex flex-column">
                    <div class="p-4 d-flex align-items-end justify-content-between" style="height: 170px; background: linear-gradient(135deg, #18181B, #3F3F46); color: #fff;">
                        <span class="badge rounded-pill" style="background: var(--uec-accent); color: #18181B;">Public</span>
                        <span class="badge rounded-pill bg-light text-dark">Selangor</span>
                    </div>
                    <div class="p-3 flex-grow-1 d-flex flex-column">
                        <small style="color: var(--uec-muted);">28 Dec 2026 • 8:00 PM</small>
                        <h3 class="h6 fw-bold mt-1 mb-2">UiTM Indie Night Fest</h3>
                        <p class="small flex-grow-1" style="color: var(--uec-muted);">DATC Shah Alam • Open to public & students.</p>
                        <a href="{{ url('/events/1') }}" class="btn btn-uec-accent btn-sm w-100">View Details</a>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="uec-card overflow-hidden h-100 d-flex flex-column">
                    <div class="p-4 d-flex align-items-end justify-content-between" style="height: 170px; background: linear-gradient(135deg, #27272A, #52525B); color: #fff;">
                        <span class="badge rounded-pill bg-warning text-dark">UiTM Only</span>
                        <span class="badge rounded-pill bg-light text-dark">Perak</span>
                    </div>
                    <div class="p-3 flex-grow-1 d-flex flex-column">
                        <small style="color: var(--uec-muted);">05 Jan 2027 • 9:00 AM</small>
                        <h3 class="h6 fw-bold mt-1 mb-2">Creative Design Summit 2027</h3>
                        <p class="small flex-grow-1" style="color: var(--uec-muted);">UiTM Seri Iskandar • Login required for registration.</p>
                        <a href="{{ url('/events/2') }}" class="btn btn-outline-secondary btn-sm w-100 rounded-pill">Preview Event</a>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="uec-card overflow-hidden h-100 d-flex flex-column">
                    <div class="p-4 d-flex align-items-end justify-content-between" style="height: 170px; background: linear-gradient(135deg, #18181B, #4D7C0F); color: #fff;">
                        <span class="badge rounded-pill" style="background: var(--uec-accent); color: #18181B;">Public</span>
                        <span class="badge rounded-pill bg-light text-dark">Johor</span>
                    </div>
                    <div class="p-3 flex-grow-1 d-flex flex-column">
                        <small style="color: var(--uec-muted);">12 Jan 2027 • 10:00 AM</small>
                        <h3 class="h6 fw-bold mt-1 mb-2">Southern E-Sports Cup</h3>
                        <p class="small flex-grow-1" style="color: var(--uec-muted);">UiTM Segamat • Open registration for all.</p>
                        <a href="{{ url('/events/3') }}" class="btn btn-uec-accent btn-sm w-100">View Details</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- C. Explore by State (13 Branches) -->
    <section class="mb-5">
        <div class="d-flex align-items-end justify-content-between mb-3">
            <div>
                <h2 class="h4 fw-bold mb-1">Explore by State</h2>
                <p class="small mb-0" style="color: var(--uec-muted);">Filter events from all 13 UiTM state branches.</p>
            </div>
            <a href="{{ url('/states') }}" class="text-decoration-none fw-semibold small" style="color: var(--uec-text);">See all 13 →</a>
        </div>

        <div class="d-flex flex-wrap gap-2">
            @foreach(['Selangor', 'Perak', 'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Pulau Pinang', 'Perlis', 'Sabah', 'Sarawak', 'Terengganu'] as $state)
                <a href="{{ url('/events?state=' . urlencode($state)) }}" class="uec-card px-3 py-2 text-decoration-none fw-semibold small" style="color: var(--uec-text);">
                    {{ $state }}
                </a>
            @endforeach
        </div>
    </section>

    <!-- D. Calendar Preview -->
    <section class="uec-card p-4 p-md-5 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Plan your month with Event Calendar</h2>
            <p class="small mb-0" style="color: var(--uec-muted);">See upcoming public & campus events arranged cleanly by date.</p>
        </div>
        <a href="{{ url('/calendar') }}" class="btn btn-uec-accent flex-shrink-0">Open Calendar</a>
    </section>

</div>
@endsection