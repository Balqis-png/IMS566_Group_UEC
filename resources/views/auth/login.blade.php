@extends('layouts.public')

@section('title', 'Sign In – UEC')

@section('content')
<div class="container py-4 py-md-5">
    <div class="uec-login-page">
        <div class="uec-login-page-heading">
            <span class="uec-logo-badge">UEC</span>
            <h1>Sign in to UiTM Event Calendar</h1>
            <p>Use Google for UiTM accounts or assigned credentials for IPRMSA and system administration.</p>
        </div>

        @if ($errors->any())
            <div class="uec-auth-alert" role="alert" tabindex="-1">
                <strong>Sign-in could not be completed.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('error'))
            <div class="uec-auth-alert" role="alert">{{ session('error') }}</div>
        @endif

        <div class="uec-login-options">
            <section class="uec-login-option-card" aria-labelledby="uitm-login-heading">
                <h2 id="uitm-login-heading">UiTM Student / Staff</h2>
                <p>Sign in securely with your verified UiTM Google account.</p>
                <div class="uec-auth-note">
                    <strong>Institutional email required</strong>
                    <p>Use <code>@student.uitm.edu.my</code> or <code>@staff.uitm.edu.my</code>.</p>
                </div>
                @include('auth.partials.google-sign-in')
            </section>

            <section class="uec-login-option-card" aria-labelledby="management-login-heading">
                <h2 id="management-login-heading">IPRMSA / System Admin</h2>
                <p>Use the credentials assigned to your management account.</p>
                @include('auth.partials.management-login-form', ['idPrefix' => 'page'])
            </section>
        </div>
    </div>
</div>
@endsection
