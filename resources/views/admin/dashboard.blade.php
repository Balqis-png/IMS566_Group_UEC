@extends('layouts.public')

@section('title', 'Admin Dashboard - UEC')

@section('content')
<div class="container py-5">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-2">Admin / Staff Dashboard</h1>
            <p class="text-muted mb-3">RBAC check passed (200 OK).</p>
            <a href="{{ route('dashboard') }}" class="btn btn-outline-primary btn-sm">Back to Dashboard</a>
        </div>
    </div>
</div>
@endsection