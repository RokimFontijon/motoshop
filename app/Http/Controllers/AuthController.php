<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Login, logout and registration. */
class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'The email or password is wrong.'])
                ->onlyInput('email');
        }

        // A new session id after login protects against session fixation.
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out.');
    }

    public function showRegister()
    {
        $this->ensureRegistrationIsOpen();

        return view('auth.register');
    }

    /** Public registration always creates a mechanic. Only an admin can create another admin. */
    public function register(Request $request): RedirectResponse
    {
        $this->ensureRegistrationIsOpen();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role_id' => Role::where('name', 'mechanic')->firstOrFail()->id,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Welcome! Your mechanic account is ready.');
    }

    /** ALLOW_REGISTRATION=false in .env closes the public sign-up (404). */
    private function ensureRegistrationIsOpen(): void
    {
        abort_unless(config('app.allow_registration'), 404);
    }
}
