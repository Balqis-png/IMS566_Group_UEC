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

<hr class="my-4">
<h6 class="text-center text-muted mb-3">Admin &amp; IPRMSA Branch Login</h6>

@if ($errors->any())
    <div class="alert alert-danger py-2 small">
        {{ $errors->first() }}
    </div>
@endif

<form method="POST" action="{{ route('login.attempt') }}">
    @csrf
    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" name="email" id="email" class="form-control"
               value="{{ old('email') }}" required autocomplete="email">
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <input type="password" name="password" id="password" class="form-control"
               required autocomplete="current-password">
    </div>

    <button type="submit" class="btn btn-dark w-100">Sign In</button>
</form>
@endsection