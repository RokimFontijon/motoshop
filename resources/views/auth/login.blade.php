@extends('layouts.guest')
@section('title', 'Log in')

@section('content')
    <div class="auth">
        <p class="eyebrow">Welcome back</p>
        <h1>Log in</h1>
        <p class="sub">Motorcycle repair shop system</p>

        <div class="card">
            <form method="POST" action="{{ route('login') }}" class="stack">
                @csrf
                <div>
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                           @class(['invalid' => $errors->has('email')])>
                </div>
                <div>
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" required>
                        <button type="button" class="password-toggle" onclick="togglePassword(this)"
                                aria-label="Show password" title="Show password">
                            {{-- eye (shown while the password is hidden) --}}
                            <svg class="icon-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                            </svg>
                            {{-- eye with a slash (shown while the password is visible) --}}
                            <svg class="icon-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" hidden>
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6.5 0-10-7-10-7a18.5 18.5 0 0 1 5.06-5.94"/>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 5c6.5 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19"/>
                                <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="2" y1="2" x2="22" y2="22"/>
                            </svg>
                        </button>
                    </div>
                </div>
                <label class="inline-check" style="padding-bottom: 0;">
                    <input type="checkbox" name="remember" value="1"> Remember me
                </label>
                <button type="submit" class="btn" style="width: 100%;">Log in</button>
            </form>
        </div>

        @if (config('app.allow_registration'))
            <p style="text-align: center;">No account yet? <a href="{{ route('register') }}">Register as a mechanic</a></p>
        @endif
    </div>

    <script>
        // Shows or hides the password, and swaps the eye icon.
        function togglePassword(button) {
            const input = button.previousElementSibling;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            // SVG icons need setAttribute/removeAttribute for "hidden" (they have no .hidden property).
            button.querySelector('.icon-eye').toggleAttribute('hidden', show);
            button.querySelector('.icon-eye-off').toggleAttribute('hidden', !show);
            button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            button.title = show ? 'Hide password' : 'Show password';
        }
    </script>
@endsection