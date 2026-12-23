@extends('layouts.public')

@section('title', 'Login - UEC')

@section('content')
<div class="container py-5" style="max-width: 480px;">
    <div class="card shadow-sm">
        <div class="card-body p-4 text-center">
            <h1 class="h4 mb-3">Sign in to UEC</h1>

            @if (session('error'))
                <div class="alert alert-danger text-start">
                    {{ session('error') }}
                </div>
            @endif

            <a href="{{ route('google.redirect') }}" class="btn btn-primary w-100">
                Continue with UiTM Google
            </a>
        </div>
    </div>
</div>
@endsection