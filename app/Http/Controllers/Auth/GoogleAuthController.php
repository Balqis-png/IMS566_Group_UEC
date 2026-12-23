<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    private const ALLOWED_DOMAINS = [
        'student.uitm.edu.my',
        'staff.uitm.edu.my',
    ];

    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
            $email = strtolower((string) $googleUser->getEmail());
            $domain = Str::after($email, '@');

            if (! in_array($domain, self::ALLOWED_DOMAINS, true)) {
                return redirect('/login')->withErrors([
                    'email' => 'Please use an @student.uitm.edu.my or @staff.uitm.edu.my account.',
                ]);
            }

            $defaultUserType = $domain === 'staff.uitm.edu.my' ? 'staff' : 'student';

            $user = User::firstOrCreate(
                ['email' => $email],
                [
                    'name' => $googleUser->getName() ?: 'UiTM User',
                    'password' => bcrypt(Str::random(32)),
                    'user_type' => $defaultUserType,
                    'avatar_path' => $googleUser->getAvatar(),
                    'is_active' => true,
                ]
            );

            if (isset($user->is_active) && ! $user->is_active) {
                return redirect('/login')->withErrors([
                    'email' => 'Your account is inactive. Please contact the administrator.',
                ]);
            }

            $user->update(['avatar_path' => $googleUser->getAvatar()]);

            Auth::login($user, true);
            request()->session()->regenerate();

            return redirect()->intended('/dashboard');
        } catch (Throwable $e) {
            Log::error('Google OAuth callback failed', ['error' => $e->getMessage()]);

            return redirect('/login')->withErrors([
                'email' => 'Google sign-in failed. Please try again.',
            ]);
        }
    }
}