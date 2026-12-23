@extends('layouts.public')

@section('title', 'IPRMSA Branch Dashboard — UEC')

@section('content')
<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="fw-bold mb-1">
                {{ $branch->name ?? 'IPRMSA Branch' }} Dashboard
            </h1>
            <p class="text-muted mb-0">
                Role view: <strong>{{ $isLead ? 'Ketua Staff (Branch Lead)' : 'Branch Staff' }}</strong>
            </p>
        </div>
        <span class="badge bg-dark">Branch ID: {{ $branchId }}</span>
    </div>

    @if($isLead)
        <div class="alert alert-info">
            Ketua Staff controls: event approvals, branch announcements, and branch member oversight.
        </div>
    @else
        <div class="alert alert-secondary">
            Branch Staff workspace: manage branch events, registrations, ticket scanning, and attendance.
        </div>
    @endif
</div>
@endsection