@extends('layouts.public')

@section('title', 'Explore Events – UEC')

@section('content')
<div class="container py-5">
    <!-- Header Section -->
    <div class="mb-4">
        <span class="badge rounded-pill px-3 py-2 mb-2 fw-semibold"
              style="background-color: var(--uec-accent); color: #18181B;">
            Discover Events
        </span>
        <h1 class="fw-bold display-6 mb-2" style="color: var(--uec-text);">Explore Events</h1>
        <p class="mb-0" style="color: var(--uec-text); opacity: 0.75;">
            Find concerts, workshops, sports, and community programmes across all 13 UiTM state branches.
        </p>
    </div>

    <!-- Search & Filter Bar -->
    <div class="card border-0 shadow-sm rounded-4 p-3 p-md-4 mb-5"
         style="background-color: var(--uec-card); border: 1px solid var(--uec-border) !important;">
        <form id="eventFilterForm" class="row g-3 align-items-end">
            <!-- Search -->
            <div class="col-12 col-lg-4">
                <label class="form-label small fw-semibold" style="color: var(--uec-text);">Search Event</label>
                <input type="text" id="filterSearch" class="form-control rounded-3"
                       placeholder="Search title, venue, or organizer..."
                       style="background-color: var(--uec-bg); color: var(--uec-text); border-color: var(--uec-border);">
            </div>

            <!-- Filter by State -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold" style="color: var(--uec-text);">State</label>
                <select id="filterState" class="form-select rounded-3"
                        style="background-color: var(--uec-bg); color: var(--uec-text); border-color: var(--uec-border);">
                    <option value="">All States</option>
                    <option value="Selangor">Selangor</option>
                    <option value="Perak">Perak</option>
                    <option value="Johor">Johor</option>
                    <option value="Pulau Pinang">Pulau Pinang</option>
                    <option value="Melaka">Melaka</option>
                    <option value="Negeri Sembilan">Negeri Sembilan</option>
                    <option value="Pahang">Pahang</option>
                    <option value="Terengganu">Terengganu</option>
                    <option value="Kelantan">Kelantan</option>
                    <option value="Kedah">Kedah</option>
                    <option value="Perlis">Perlis</option>
                    <option value="Sabah">Sabah</option>
                    <option value="Sarawak">Sarawak</option>
                </select>
            </div>

            <!-- Filter by Category -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold" style="color: var(--uec-text);">Category</label>
                <select id="filterCategory" class="form-select rounded-3"
                        style="background-color: var(--uec-bg); color: var(--uec-text); border-color: var(--uec-border);">
                    <option value="">All Categories</option>
                    <option value="Music & Concert">Music & Concert</option>
                    <option value="Tech & Workshop">Tech & Workshop</option>
                    <option value="Sports">Sports</option>
                    <option value="Academic">Academic</option>
                    <option value="Community">Community</option>
                </select>
            </div>

            <!-- Filter by Date -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold" style="color: var(--uec-text);">Date</label>
                <input type="date" id="filterDate" class="form-control rounded-3"
                       style="background-color: var(--uec-bg); color: var(--uec-text); border-color: var(--uec-border);">
            </div>

            <!-- Filter by Visibility -->
            <div class="col-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold" style="color: var(--uec-text);">Access</label>
                <select id="filterAccess" class="form-select rounded-3"
                        style="background-color: var(--uec-bg); color: var(--uec-text); border-color: var(--uec-border);">
                    <option value="">All Events</option>
                    <option value="Public">Public</option>
                    <option value="UiTM Only">UiTM Only</option>
                </select>
            </div>
        </form>
    </div>

    <!-- Event Cards Grid (Dummy Data untuk Preview UI - nanti Jiha sambung ke Database) -->
    @php
        $dummyEvents = [
            [
                'id' => 1,
                'title' => 'UiTM Shah Alam Music Fest 2026',
                'state' => 'Selangor',
                'state_color' => '#C92A2A',
                'category' => 'Music & Concert',
                'date' => '2026-12-28',
                'display_date' => '28 Dec 2026 • 8:00 PM',
                'venue' => 'Dewan Agung Tuanku Canselor (DATC)',
                'organizer' => 'MPP UiTM Shah Alam',
                'access' => 'Public',
                'image' => 'https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?auto=format&fit=crop&w=800&q=80',
            ],
            [
                'id' => 2,
                'title' => 'Laravel & AI Hackathon',
                'state' => 'Perak',
                'state_color' => '#F59F00',
                'category' => 'Tech & Workshop',
                'date' => '2027-01-05',
                'display_date' => '05 Jan 2027 • 9:00 AM',
                'venue' => 'Kompleks Star, UiTM Tapah',
                'organizer' => 'FSKM Society',
                'access' => 'UiTM Only',
                'image' => 'https://images.unsplash.com/photo-1504384308090-c894fdcc538d?auto=format&fit=crop&w=800&q=80',
            ],
            [
                'id' => 3,
                'title' => 'Southern Run For Unity',
                'state' => 'Johor',
                'state_color' => '#1864AB',
                'category' => 'Sports',
                'date' => '2027-01-12',
                'display_date' => '12 Jan 2027 • 6:30 AM',
                'venue' => 'Padang Utama, UiTM Segamat',
                'organizer' => 'Unit Sukan UiTM Johor',
                'access' => 'Public',
                'image' => 'https://images.unsplash.com/photo-1452626038306-9aae5e071dd3?auto=format&fit=crop&w=800&q=80',
            ],
            [
                'id' => 4,
                'title' => 'Borneo Cultural & Art Night',
                'state' => 'Sarawak',
                'state_color' => '#E67700',
                'category' => 'Community',
                'date' => '2027-01-18',
                'display_date' => '18 Jan 2027 • 7:30 PM',
                'venue' => 'Auditorium, UiTM Samarahan',
                'organizer' => 'Kelab Kebudayaan Sarawak',
                'access' => 'Public',
                'image' => 'https://images.unsplash.com/photo-1511578314322-379afb476865?auto=format&fit=crop&w=800&q=80',
            ],
            [
                'id' => 5,
                'title' => 'Penang Digital Design Summit',
                'state' => 'Pulau Pinang',
                'state_color' => '#0B7285',
                'category' => 'Academic',
                'date' => '2027-01-22',
                'display_date' => '22 Jan 2027 • 10:00 AM',
                'venue' => 'Dewan Besar, UiTM Permatang Pauh',
                'organizer' => 'Persatuan Seni Reka',
                'access' => 'UiTM Only',
                'image' => 'https://images.unsplash.com/photo-1540575467063-178a50c2df87?auto=format&fit=crop&w=800&q=80',
            ],
            [
                'id' => 6,
                'title' => 'Melaka Heritage Food Festival',
                'state' => 'Melaka',
                'state_color' => '#5C940D',
                'category' => 'Community',
                'date' => '2027-01-30',
                'display_date' => '30 Jan 2027 • 4:00 PM',
                'venue' => 'Dataran Lendu, UiTM Alor Gajah',
                'organizer' => 'IPRMSA UiTM Melaka',
                'access' => 'Public',
                'image' => 'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=800&q=80',
            ],
        ];
    @endphp

    <div class="row g-4" id="eventsGrid">
        @foreach($dummyEvents as $event)
        <div class="col-12 col-md-6 col-lg-4 event-item"
             data-title="{{ strtolower($event['title'] . ' ' . $event['venue'] . ' ' . $event['organizer']) }}"
             data-state="{{ $event['state'] }}"
             data-category="{{ $event['category'] }}"
             data-date="{{ $event['date'] }}"
             data-access="{{ $event['access'] }}">
            <div class="card h-100 border-0 rounded-4 overflow-hidden shadow-sm"
                 style="background-color: var(--uec-card); border: 1px solid var(--uec-border) !important; transition: transform 0.25s ease;">
                <!-- Poster Image -->
                <div class="position-relative">
                    <img src="{{ $event['image'] }}" alt="{{ $event['title'] }}"
                         class="w-100 object-fit-cover" style="height: 200px;">
                    
                    <!-- State Badge -->
                    <span class="badge position-absolute top-0 start-0 m-3 px-2 py-1 rounded-pill text-white"
                          style="background-color: {{ $event['state_color'] }}; font-size: 0.75rem;">
                        {{ $event['state'] }}
                    </span>

                    <!-- Public / UiTM Only Badge -->
                    <span class="badge position-absolute top-0 end-0 m-3 px-2 py-1 rounded-pill"
                          style="{{ $event['access'] === 'Public' ? 'background-color: #C4F044; color: #18181B;' : 'background-color: #18181B; color: #FFFFFF;' }} font-size: 0.75rem;">
                        {{ $event['access'] }}
                    </span>
                </div>

                <!-- Card Body -->
                <div class="card-body d-flex flex-column p-4">
                    <span class="small fw-semibold mb-1" style="color: var(--uec-text); opacity: 0.65;">
                        {{ $event['category'] }}
                    </span>
                    <h5 class="fw-bold mb-2" style="color: var(--uec-text);">{{ $event['title'] }}</h5>
                    
                    <p class="small mb-1" style="color: var(--uec-text); opacity: 0.8;">
                        📅 {{ $event['display_date'] }}
                    </p>
                    <p class="small mb-3" style="color: var(--uec-text); opacity: 0.8;">
                        📍 {{ $event['venue'] }}
                    </p>

                    <div class="mt-auto pt-3 border-top d-flex align-items-center justify-content-between"
                         style="border-color: var(--uec-border) !important;">
                        <small style="color: var(--uec-text); opacity: 0.65;">By {{ $event['organizer'] }}</small>
                        <a href="{{ url('/events/' . $event['id']) }}" class="btn btn-sm rounded-pill px-3 fw-semibold"
                           style="background-color: var(--uec-accent); color: #18181B;">
                            View Details
                        </a>
                    </div>
                </div>
            </div>
        </div>
        @endforeach
    </div>

    <!-- Empty State Message -->
    <div id="noEventsMessage" class="text-center py-5 d-none">
        <h5 class="fw-bold" style="color: var(--uec-text);">No events found</h5>
        <p class="small" style="color: var(--uec-text); opacity: 0.7;">Try adjusting your search or filters.</p>
    </div>
</div>

<!-- Client-side Filter Script (supaya demo terus berfungsi sebelum Jiha sambung DB) -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const search = document.getElementById('filterSearch');
    const state = document.getElementById('filterState');
    const category = document.getElementById('filterCategory');
    const date = document.getElementById('filterDate');
    const access = document.getElementById('filterAccess');
    const items = document.querySelectorAll('.event-item');
    const emptyMsg = document.getElementById('noEventsMessage');

    function filterEvents() {
        let visibleCount = 0;
        const q = search.value.toLowerCase().trim();

        items.forEach(item => {
            const matchSearch = !q || item.dataset.title.includes(q);
            const matchState = !state.value || item.dataset.state === state.value;
            const matchCategory = !category.value || item.dataset.category === category.value;
            const matchDate = !date.value || item.dataset.date === date.value;
            const matchAccess = !access.value || item.dataset.access === access.value;

            if (matchSearch && matchState && matchCategory && matchDate && matchAccess) {
                item.classList.remove('d-none');
                visibleCount++;
            } else {
                item.classList.add('d-none');
            }
        });

        emptyMsg.classList.toggle('d-none', visibleCount > 0);
    }

    [search, state, category, date, access].forEach(el => {
        el.addEventListener('input', filterEvents);
        el.addEventListener('change', filterEvents);
    });
});
</script>
@endsection