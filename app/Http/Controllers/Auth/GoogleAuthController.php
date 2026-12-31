<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\BranchAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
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
            $rawUser = $googleUser->getRaw();

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)
                || ! filter_var($rawUser['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return redirect('/login')->withErrors([
                    'email' => 'Google must verify your email address before sign-in.',
                ]);
            }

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
                    'email_verified_at' => now(),
                    'avatar_path' => $googleUser->getAvatar(),
                    'is_active' => true,
                ]
            );

            if (isset($user->is_active) && ! $user->is_active) {
                return redirect('/login')->withErrors([
                    'email' => 'Your account is inactive. Please contact the administrator.',
                ]);
            }

            if ($googleUser->getAvatar() !== null) {
                $user->avatar_path = $googleUser->getAvatar();
            }
            $user->email_verified_at ??= now();
            $user->save();

            // Sync IPRMSA branch assignment from approved branch_email_addresses
            app(BranchAccessService::class)->syncBranchFromEmail($user);

            // Assign default role in user_roles if none exists yet
            $this->syncDefaultRoleFromGoogle($user, $domain);

            Auth::login($user, true);
            request()->session()->regenerate();

            if ($user->hasRole('system_admin')) {
                return redirect()->intended(route('admin.dashboard'));
            }

            if ($user->hasRole(['iprmsa_ketua_staff', 'iprmsa_branch_staff'])) {
                return redirect()->intended(route('branch.dashboard'));
            }

            if (Route::has('student.dashboard') && $user->hasRole('uitm_student')) {
                return redirect()->intended(route('student.dashboard'));
            }

            return Route::has('dashboard')
                ? redirect()->intended(route('dashboard'))
                : redirect()->intended('/');
        } catch (Throwable $e) {
            Log::error('Google OAuth callback failed', ['error' => $e->getMessage()]);

            return redirect('/login')->withErrors([
                'email' => 'Google sign-in failed. Please try again.',
            ]);
        }
    }

    private function syncDefaultRoleFromGoogle(User $user, string $domain): void
    {
        if (! Schema::hasTable('user_roles') || ! Schema::hasTable('roles')) {
            return;
        }

        $hasExistingRole = DB::table('user_roles')
            ->where('user_id', $user->id)
            ->exists();

        if ($hasExistingRole) {
            return;
        }

        $roleSlug = $domain === 'staff.uitm.edu.my' ? 'uitm_staff' : 'uitm_student';
        $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');

        if ($roleId) {
            DB::table('user_roles')->insertOrIgnore([
                'user_id' => $user->id,
                'role_id' => $roleId,
            ]);
        }
    }
}
