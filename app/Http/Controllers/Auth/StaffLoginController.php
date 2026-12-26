<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class StaffLoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = strtolower($credentials['email']);
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        // 1. Verify account exists and password matches
        if (! $user || ! $user->password || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput(['email' => $email, 'auth_tab' => 'management'])
                ->withErrors(['email' => 'Invalid email or password.']);
        }

        if (! $user->is_active) {
            return back()
                ->withInput(['email' => $email, 'auth_tab' => 'management'])
                ->withErrors(['email' => 'Your account is inactive. Please contact the administrator.']);
        }

        // 2. Allow password login only for System Admin & IPRMSA Branch roles
        if (! $user->hasRole(['system_admin', 'iprmsa_ketua_staff', 'iprmsa_branch_staff'])) {
            return back()
                ->withInput(['email' => $email, 'auth_tab' => 'management'])
                ->withErrors(['email' => 'This account is not allowed to sign in with a password. Please use Sign in with Google.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        // 3. Redirect based on role
        if ($user->hasRole('system_admin')) {
            return redirect()->intended(route('admin.dashboard'));
        }

        return redirect()->intended(route('branch.dashboard'));
    }
}
