@extends('layouts.public')

@section('title', 'Dashboard - UEC')

@section('content')
<div class="container py-5">
    <div class="card shadow-sm">
        <div class="card-body p-4">
            <h1 class="h4 mb-2">Welcome, {{ $user->name ?? 'User' }}</h1>
            <p class="text-muted mb-1">Email: {{ $user->email ?? '-' }}</p>
            <p class="text-muted mb-3">Role / Type: {{ $user->user_type ?? '-' }}</p>

            <div class="d-flex gap-2">
                @if ($user->hasRole('system_admin'))
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-dark btn-sm">Admin Dashboard</a>
                @endif
                @if ($user->hasRole(['iprmsa_ketua_staff', 'iprmsa_branch_staff']))
                    <a href="{{ route('branch.dashboard') }}" class="btn btn-outline-dark btn-sm">Branch Dashboard</a>
                @endif

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Logout</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
