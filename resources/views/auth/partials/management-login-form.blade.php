@php
    $managementLoginContext = old('auth_tab') === 'management';
@endphp

<form method="POST" action="{{ route('login.attempt') }}" class="uec-auth-form">
    @csrf
    <input type="hidden" name="auth_tab" value="management">

    <div class="uec-auth-field">
        <label for="{{ $idPrefix }}-email">Assigned account email</label>
        <input
            type="email"
            name="email"
            id="{{ $idPrefix }}-email"
            class="form-control"
            value="{{ old('email') }}"
            autocomplete="username"
            inputmode="email"
            required
            @if ($managementLoginContext && $errors->has('email')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-email-error" @endif
        >
        @if ($managementLoginContext)
            @error('email')
                <p id="{{ $idPrefix }}-email-error" class="uec-auth-error" role="alert">{{ $message }}</p>
            @enderror
        @endif
    </div>

    <div class="uec-auth-field">
        <label for="{{ $idPrefix }}-password">Password</label>
        <div class="uec-password-field">
            <input
                type="password"
                name="password"
                id="{{ $idPrefix }}-password"
                class="form-control"
                autocomplete="current-password"
                required
                @if ($managementLoginContext && $errors->has('password')) aria-invalid="true" aria-describedby="{{ $idPrefix }}-password-error" @endif
            >
            <button
                type="button"
                class="uec-password-toggle"
                data-password-toggle
                data-password-input="{{ $idPrefix }}-password"
                aria-controls="{{ $idPrefix }}-password"
                aria-label="Show password"
                aria-pressed="false"
            >Show</button>
        </div>
        @if ($managementLoginContext)
            @error('password')
                <p id="{{ $idPrefix }}-password-error" class="uec-auth-error" role="alert">{{ $message }}</p>
            @enderror
        @endif
    </div>

    <button type="submit" class="uec-auth-submit">Sign In</button>
</form>
