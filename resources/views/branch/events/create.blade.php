@extends('layouts.public')

@section('title', 'Create Event – UEC')

@section('content')
<main class="container py-4 py-lg-5 uec-event-form-page">
    <header class="mb-4">
        <a href="{{ route('branch.events.index') }}" class="text-decoration-none">← Back to Event Management</a>
        <p class="text-uppercase small fw-semibold text-secondary mt-3 mb-1">{{ $branch->name }}</p>
        <h1 class="h2 mb-2">Create an event</h1>
        <p class="text-secondary mb-0">{{ $canDirectPublish ? 'Create an event for your branch. It will be published under your branch-head authority.' : 'Save an event draft for your branch. Saving a draft does not submit it for approval.' }}</p>
    </header>

    @if ($errors->has('form'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('form') }}</div>
    @endif

    @include('branch.events.form')
</main>
@endsection
