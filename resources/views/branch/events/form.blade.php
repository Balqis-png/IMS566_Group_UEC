@php($isEditing = $event !== null)

<form method="POST" action="{{ $isEditing ? route('branch.events.update', $event) : route('branch.events.store') }}" enctype="multipart/form-data" class="d-grid gap-4">
    @csrf
    @if ($isEditing)
        @method('PUT')
    @endif

    <section class="card p-3 p-md-4" aria-labelledby="eventInformationHeading">
        <h2 id="eventInformationHeading" class="h4">Event Information</h2>
        <div class="row g-3">
            <div class="col-12">
                <label for="eventTitle" class="form-label">Event title <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <input id="eventTitle" name="title" type="text" maxlength="200" value="{{ old('title', $event?->title) }}" class="form-control @error('title') is-invalid @enderror" required aria-describedby="eventTitleHelp @error('title') eventTitleError @enderror">
                <div id="eventTitleHelp" class="form-text">Up to 200 characters.</div>
                @error('title')<div id="eventTitleError" class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12">
                <label for="eventDescription" class="form-label">Description <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <textarea id="eventDescription" name="description" rows="6" class="form-control @error('description') is-invalid @enderror" required aria-describedby="eventDescriptionHelp @error('description') eventDescriptionError @enderror">{{ old('description', $event?->description) }}</textarea>
                <div id="eventDescriptionHelp" class="form-text">Describe the event for people who can access it.</div>
                @error('description')<div id="eventDescriptionError" class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label for="categoryId" class="form-label">Category <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <select id="categoryId" name="category_id" class="form-select @error('category_id') is-invalid @enderror" required>
                    <option value="">Choose a category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $event?->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <span class="form-label d-block">Organizer branch</span>
                <output class="form-control-plaintext fw-semibold" aria-label="Organizer branch">{{ $branch->name }} — {{ $branch->state?->name }}</output>
            </div>
            <div class="col-12 col-md-6">
                <label for="campusId" class="form-label">Campus <span class="text-secondary">(optional)</span></label>
                <select id="campusId" name="campus_id" class="form-select @error('campus_id') is-invalid @enderror">
                    <option value="">No campus selected</option>
                    @foreach ($campuses as $campus)
                        <option value="{{ $campus->id }}" @selected((string) old('campus_id', $event?->campus_id) === (string) $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
                @error('campus_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label for="venue" class="form-label">Venue <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <input id="venue" name="venue" type="text" maxlength="255" value="{{ old('venue', $event?->venue) }}" class="form-control @error('venue') is-invalid @enderror" required>
                @error('venue')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </section>

    <section class="card p-3 p-md-4" aria-labelledby="eventScheduleHeading">
        <h2 id="eventScheduleHeading" class="h4">Event Schedule</h2>
        <p class="text-secondary">All event times use Malaysia Time (MYT, UTC+8).</p>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label for="startDatetime" class="form-label">Start date and time <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <input id="startDatetime" name="start_datetime" type="datetime-local" value="{{ old('start_datetime', $event ? $eventTimezone->formatForUser($event->start_datetime, 'Y-m-d\\TH:i') : '') }}" class="form-control @error('start_datetime') is-invalid @enderror" required>
                @error('start_datetime')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label for="endDatetime" class="form-label">End date and time <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
                <input id="endDatetime" name="end_datetime" type="datetime-local" value="{{ old('end_datetime', $event ? $eventTimezone->formatForUser($event->end_datetime, 'Y-m-d\\TH:i') : '') }}" class="form-control @error('end_datetime') is-invalid @enderror" required>
                @error('end_datetime')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </section>

    <section class="card p-3 p-md-4" aria-labelledby="registrationSettingsHeading" data-registration-settings>
        <h2 id="registrationSettingsHeading" class="h4">Registration Settings</h2>
        <p class="text-secondary">These optional details describe participant registration for eligible event visibility.</p>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label for="registrationDeadline" class="form-label">Registration deadline <span class="text-secondary">(optional)</span></label>
                <input id="registrationDeadline" name="registration_deadline" type="datetime-local" value="{{ old('registration_deadline', $event?->registration_deadline ? $eventTimezone->formatForUser($event->registration_deadline, 'Y-m-d\\TH:i') : '') }}" class="form-control @error('registration_deadline') is-invalid @enderror">
                @error('registration_deadline')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 col-md-6">
                <label for="capacity" class="form-label">Participant capacity <span class="text-secondary">(optional)</span></label>
                <input id="capacity" name="capacity" type="number" min="1" step="1" value="{{ old('capacity', $event?->capacity) }}" class="form-control @error('capacity') is-invalid @enderror">
                @error('capacity')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    </section>
    <div class="uec-branch-only-note mb-0" role="status" data-branch-only-notice hidden>
        Branch Only events are internal management records. They do not accept participant registration or issue QR tickets.
    </div>

    <section class="card p-3 p-md-4" aria-labelledby="eventVisibilityHeading">
        <h2 id="eventVisibilityHeading" class="h4">Event Visibility</h2>
        <label for="visibility" class="form-label">Who can discover this event? <span aria-hidden="true">*</span><span class="visually-hidden">required</span></label>
        <select id="visibility" name="visibility" class="form-select @error('visibility') is-invalid @enderror" required aria-describedby="visibilityGuidance">
            @foreach (\App\EventVisibility::labels() as $value => $label)
                <option value="{{ $value }}" @selected(old('visibility', $event?->visibility ?? 'public') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('visibility')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div id="visibilityGuidance" class="d-grid gap-2 mt-3">
            <p class="mb-0"><strong>Public:</strong> Discoverable by public users after approval and publication.</p>
            <p class="mb-0"><strong>Public &amp; UiTM:</strong> Discoverable by public users and eligible, verified UiTM participants after approval and publication. Its audience overlaps with Public; this label makes UiTM access explicit.</p>
            <p class="mb-0"><strong>UiTM Only:</strong> Discoverable by eligible, verified UiTM participant accounts after approval and publication.</p>
            <p class="mb-0"><strong>Branch Only:</strong> Visible only to authorized branch management. It is not available for participant registration or QR tickets.</p>
        </div>
    </section>

    <section class="card p-3 p-md-4" aria-labelledby="eventPosterHeading">
        <h2 id="eventPosterHeading" class="h4">Event Poster <span class="text-secondary fw-normal">(optional)</span></h2>
        <p id="posterGuidance" class="text-secondary">JPG, JPEG, PNG, or WebP. Maximum file size: 5 MB. The poster is stored privately and shown only to users authorized to view the event.</p>
        @if ($isEditing)
            <div class="mb-3">
                <label for="posterAction" class="form-label">Current poster action</label>
                <select id="posterAction" name="poster_action" class="form-select @error('poster_action') is-invalid @enderror">
                    <option value="keep" @selected(old('poster_action', 'keep') === 'keep')>Keep current poster</option>
                    <option value="replace" @selected(old('poster_action') === 'replace')>Replace poster</option>
                    <option value="remove" @selected(old('poster_action') === 'remove')>Remove poster</option>
                </select>
                @error('poster_action')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if ($currentImage)
                    <img src="{{ route('event-images.show', $currentImage) }}" alt="Current event poster" class="img-fluid rounded border mt-3 uec-poster-preview">
                @else
                    <p class="small text-secondary mt-2 mb-0">No current poster.</p>
                @endif
            </div>
        @endif
        <div class="mb-3">
            <label for="poster" class="form-label">{{ $isEditing ? 'New poster file' : 'Choose poster' }}</label>
            <input id="poster" name="poster" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control @error('poster') is-invalid @enderror" aria-describedby="posterGuidance posterStatus @error('poster') posterError @enderror">
            @error('poster')<div id="posterError" class="invalid-feedback">{{ $message }}</div>@enderror
            <p id="posterStatus" class="small mt-2 mb-0" role="status" aria-live="polite"></p>
        </div>
        <div class="mb-3">
            <label for="posterCaption" class="form-label">Poster caption <span class="text-secondary">(optional)</span></label>
            <input id="posterCaption" name="poster_caption" type="text" maxlength="200" value="{{ old('poster_caption', $currentImage?->caption) }}" class="form-control @error('poster_caption') is-invalid @enderror">
            @error('poster_caption')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div data-poster-preview-container hidden>
            <img data-poster-preview src="" alt="Selected event poster preview" class="img-fluid rounded border uec-poster-preview">
            <div class="mt-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-poster-remove>Remove selected poster</button>
            </div>
        </div>
    </section>

    <div class="d-flex flex-column flex-sm-row justify-content-end gap-2">
        <a href="{{ route('branch.events.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-dark">{{ $isEditing ? 'Save Changes' : ($canDirectPublish ? 'Create & Publish Event' : 'Save as Draft') }}</button>
    </div>
</form>
