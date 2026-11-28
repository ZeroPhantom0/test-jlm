<?php
// app/Http/Controllers/AuthController.php

namespace App\Http\Controllers;

use App\Mail\AccountRegisteredMail;
use App\Mail\LoginVerificationCodeMail;
use App\Mail\PasswordResetMail;
use App\Models\IdentityVerification;
use App\Models\LoginVerificationCode;
use App\Models\PersonalInformation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Services\PendingSignup;
use App\Services\IdScanResult;
use App\Support\InputRules;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    /** Valid ID types accepted on the identity verification step (no "other"). */
    private const ID_TYPES = \App\Services\PhilippineIdVerifier::ID_TYPES;

    // ============ TENANT LOGIN (STEP 1) ============
    public function showLogin()
    {
        return Inertia::render('Auth/Login', [
            'flash' => [
                'error' => session('error'),
            ],
        ]);
    }

    // ============ LOGIN VALIDATION (shared by tenant + admin) ============

    /** Same rules and wording as the inline validation on both login pages. */
    private function validateLogin(Request $request): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        return $request->validate([
            'email'    => InputRules::email(),
            // Generous cap so accounts created before the 64-char limit can still sign in
            'password' => ['required', 'string', 'max:255'],
        ], [
            'email.required'    => 'Email address is required.',
            'email.email'       => 'Enter a valid email address, e.g. name@example.com.',
            'email.max'         => 'Email address must not exceed ' . InputRules::EMAIL . ' characters.',
            'password.required' => 'Password is required.',
            'password.max'      => 'Password must not exceed 255 characters.',
        ]);
    }

    /** 5 failed attempts per email + IP, then a 60-second lockout. */
    private function loginThrottleKey(Request $request, string $portal): string
    {
        return 'login:' . $portal . ':' . sha1(strtolower((string) $request->input('email')) . '|' . $request->ip());
    }

    private function tooManyAttemptsResponse(string $key)
    {
        $seconds = RateLimiter::availableIn($key);

        return back()->withErrors([
            'credentials' => "Too many login attempts. Please try again in {$seconds} second" . ($seconds === 1 ? '' : 's') . '.',
        ])->onlyInput('email');
    }

    private function invalidCredentialsResponse(string $key)
    {
        RateLimiter::hit($key, 60);
        $left = max(0, 5 - RateLimiter::attempts($key));

        return back()->withErrors([
            // Generic on purpose: never reveal whether the email exists
            'credentials' => 'Incorrect email or password. Please check your details and try again.'
                . ($left > 0 && $left <= 2 ? " ({$left} attempt" . ($left === 1 ? '' : 's') . ' left)' : ''),
        ])->onlyInput('email');
    }

    public function login(Request $request)
    {
        $credentials = $this->validateLogin($request);
        $throttleKey = $this->loginThrottleKey($request, 'tenant');

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return $this->tooManyAttemptsResponse($throttleKey);
        }

        if (! Auth::validate($credentials)) {
            AuditLogger::log([
                'action'      => 'LOGIN FAILED',
                'module'      => 'AUTHENTICATION',
                'description' => 'Failed login attempt for ' . $request->input('email'),
                'status'      => 'error',
                'user_name'   => 'Unknown',
                'user_role'   => 'Unknown',
            ]);

            return $this->invalidCredentialsResponse($throttleKey);
        }

        RateLimiter::clear($throttleKey);

        $user = User::where('email', $credentials['email'])->firstOrFail();

        // 🛑 BLOCK ADMINS from using the tenant login
        if ($user->isAdmin()) {
            return back()->withErrors([
                'email' => 'This is an administrator account. Please sign in through the admin portal.',
            ])->onlyInput('email');
        }

        // "Remember me" was removed — sessions always end on logout / expiry
        return $this->beginVerification($user, false, 'password');
    }

    // ============ ADMIN LOGIN (STEP 1) ============
    public function showAdminLogin()
    {
        return Inertia::render('Auth/AdminLogin', [
            'flash' => [
                'error' => session('error'),
            ],
        ]);
    }

    public function adminLogin(Request $request)
    {
        $credentials = $this->validateLogin($request);
        $throttleKey = $this->loginThrottleKey($request, 'admin');

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return $this->tooManyAttemptsResponse($throttleKey);
        }

        if (! Auth::validate($credentials)) {
            AuditLogger::log([
                'action'      => 'LOGIN FAILED',
                'module'      => 'AUTHENTICATION',
                'description' => 'Failed admin login attempt for ' . $request->input('email'),
                'status'      => 'error',
                'user_name'   => 'Unknown',
                'user_role'   => 'Unknown',
            ]);

            return $this->invalidCredentialsResponse($throttleKey);
        }

        RateLimiter::clear($throttleKey);

        $user = User::where('email', $credentials['email'])->firstOrFail();

        // 🛑 BLOCK NON-ADMINS from using the admin login
        if (! $user->isAdmin()) {
            return back()->withErrors([
                'email' => 'This account does not have administrator access. Tenants should sign in through the tenant portal.',
            ])->onlyInput('email');
        }

        return $this->beginAdminVerification($user);
    }

    // ============ GOOGLE OAUTH ============
    public function redirectToGoogle(Request $request)
    {
        // "Remember me" was removed from login
        $request->session()->forget('google_remember');

        try {
            return Socialite::driver('google')->redirect();
        } catch (\Laravel\Socialite\Exceptions\DriverMissingConfigurationException $e) {
            report($e);
            return redirect()->route('login')->with(
                'error',
                'Google login is not configured. Please contact the administrator.'
            );
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('login')->with(
                'error',
                'Could not start Google sign-in. Please try again.'
            );
        }
    }

    // ⬇️ CHANGED — brand-new users are NOT persisted until Terms are accepted
    public function handleGoogleCallback(Request $request)
    {
        if ($request->has('error')) {
            return redirect()->route('login')->with(
                'error',
                'Google sign-in was cancelled.'
            );
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('login')->with(
                'error',
                'Google sign-in failed. Please try again.'
            );
        }

        $email = $googleUser->getEmail();

        if (! $email) {
            return redirect()->route('login')->with(
                'error',
                'Google did not return an email address.'
            );
        }

        $remember = false; // "Remember me" was removed from login

        $user = User::where('email', $email)->first();

        // ────────────────────────────────────────────────────────
        // EXISTING user → straight to OTP (no terms gate)
        // ────────────────────────────────────────────────────────
        if ($user) {
            if ($user->isAdmin()) {
                return redirect()->route('admin.login')->with(
                    'error',
                    'Administrators must log in via the admin portal.'
                );
            }

            // Safety: if an existing user somehow has no terms_accepted_at,
            // send them back through the gate rather than skipping it.
            if (Schema::hasColumn('users', 'terms_accepted_at') && $user->terms_accepted_at === null) {
                session([
                    'google_pending_terms' => [
                        'remember' => $remember,
                        'user_id'  => $user->id,
                        'profile'  => [
                            'name'  => $user->name,
                            'email' => $user->email,
                        ],
                    ],
                ]);

                return redirect()->route('auth.google.terms');
            }

            return $this->beginVerification($user, $remember, 'google');
        }

        // ────────────────────────────────────────────────────────
        // NEW user → stash profile in session only. NO DB writes.
        // The user/tenant rows are created in acceptGoogleTerms().
        // ────────────────────────────────────────────────────────
        session([
            'google_pending_terms' => [
                'remember' => $remember,
                'profile'  => [
                    'name'  => $googleUser->getName() ?: explode('@', $email)[0],
                    'email' => $email,
                ],
            ],
        ]);

        return redirect()->route('auth.google.terms');
    }

    // ⬇️ NEW — show the Terms acceptance gate
    public function showGoogleTerms(Request $request)
    {
        $pending = session('google_pending_terms');

        if (! $pending || empty($pending['profile']['email'])) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/GoogleTerms', [
            'name'  => $pending['profile']['name'],
            'email' => $this->maskEmail($pending['profile']['email']),
        ]);
    }

    // ⬇️ NEW — create the account only after Terms are accepted
    public function acceptGoogleTerms(Request $request)
    {
        $request->validate([
            'accepted' => ['accepted'],
        ]);

        $pending = session('google_pending_terms');

        if (! $pending || empty($pending['profile']['email'])) {
            return redirect()->route('login')->with(
                'error',
                'Your session expired. Please sign in again.'
            );
        }

        $email    = $pending['profile']['email'];
        $name     = $pending['profile']['name'];
        $remember = (bool) ($pending['remember'] ?? false);

        // Resolve an existing user (race condition safeguard).
        $user = User::where('email', $email)->first();

        if (! $user) {
            // Brand-new Google sign-up: still NOT a user. Google already proved
            // the email, so go straight to onboarding; the account is created
            // only when onboarding is finished.
            $request->session()->forget('google_pending_terms');
            PendingSignup::start([
                'source'        => 'google',
                'name'          => $name,
                'email'         => $email,
                'phone'         => null,
                'password_hash' => Hash::make(Str::random(40)), // Google-only login; can be reset later
            ]);
            $request->session()->regenerate();

            return redirect()->route('personal-information');
        }

        // Existing user reached the gate (legacy terms-accepted was null)
        if (Schema::hasColumn('users', 'terms_accepted_at') && $user->terms_accepted_at === null) {
            $user->forceFill(['terms_accepted_at' => now()])->save();
        }

        Tenant::ensureForUser($user); // idempotent

        AuditLogger::log([
            'action'       => 'SUBMIT',
            'module'       => 'AUTHENTICATION',
            'description'  => 'Accepted Terms via Google re-acceptance: ' . $email,
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        $request->session()->forget('google_pending_terms');

        return $this->beginVerification($user, $remember, 'google');
    }

    // ⬇️ NEW — clear the pending session. Nothing is in the DB yet.
    public function cancelGoogleTerms(Request $request)
    {
        $request->session()->forget('google_pending_terms');

        return redirect()->route('login')->with(
            'error',
            'You must accept the Terms and Conditions to create an account.'
        );
    }

    // ============ TENANT VERIFICATION CODE (STEP 2) ============
    private function beginVerification(User $user, bool $remember, string $method)
    {
        $verification = LoginVerificationCode::generateFor($user);

        session([
            'login_pending' => [
                'user_id'  => $user->id,
                'remember' => $remember,
                'method'   => $method,
                'token'    => $verification->token,
            ],
        ]);

        try {
            Mail::to($user->email)->send(new LoginVerificationCodeMail($verification));
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('login.verify');
    }

    public function showVerify(Request $request)
    {
        $pending = session('login_pending');

        if (! $pending) {
            return redirect()->route('login')->with('error', 'Your session expired. Please sign in again.');
        }

        $user = User::find($pending['user_id']);

        if (! $user) {
            $request->session()->forget('login_pending');
            return redirect()->route('login')->with('error', 'User not found. Please sign in again.');
        }

        return Inertia::render('Auth/VerifyCode', [
            'email'  => $this->maskEmail($user->email),
            'method' => $pending['method'],
        ]);
    }

    public function verify(Request $request)
    {
        $pending = session('login_pending');

        if (! $pending) {
            return redirect()->route('login')->with('error', 'Your session expired. Please sign in again.');
        }

        $validated = $request->validate([
            'code' => InputRules::otp(),
        ]);

        $verification = LoginVerificationCode::where('token', $pending['token'])
            ->where('user_id', $pending['user_id'])
            ->first();

        if (! $verification || ! $verification->isValid()) {
            return back()->withErrors(['code' => 'This code has expired. Please request a new one.']);
        }

        if (! hash_equals($verification->code, $validated['code'])) {
            return back()->withErrors(['code' => 'The code you entered is incorrect.']);
        }

        $verification->update(['verified_at' => now()]);

        $user = User::findOrFail($pending['user_id']);
        $remember = (bool) ($pending['remember'] ?? false);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget('login_pending');

        AuditLogger::log([
            'action'      => 'LOGIN',
            'module'      => 'AUTHENTICATION',
            'description' => ucfirst($user->role) . ' logged in successfully' . ($pending['method'] === 'google' ? ' (Google)' : ''),
        ]);

        return $this->redirectAfterLogin($user);
    }

    public function resendCode(Request $request)
    {
        $pending = session('login_pending');

        if (! $pending) {
            return redirect()->route('login')->with('error', 'Your session expired. Please sign in again.');
        }

        $user = User::find($pending['user_id']);

        if (! $user) {
            $request->session()->forget('login_pending');
            return redirect()->route('login');
        }

        $verification = LoginVerificationCode::generateFor($user);

        session([
            'login_pending' => [
                ...$pending,
                'token' => $verification->token,
            ],
        ]);

        try {
            Mail::to($user->email)->send(new LoginVerificationCodeMail($verification));
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Could not send a new code. Please try again.');
        }

        return back()->with('success', 'A new code has been sent to your email.');
    }

    public function cancelVerification(Request $request)
    {
        $request->session()->forget('login_pending');
        return redirect()->route('login');
    }

    // ============ ADMIN VERIFICATION CODE (STEP 2) ============
    private function beginAdminVerification(User $user)
    {
        $verification = LoginVerificationCode::generateFor($user);

        session([
            'admin_login_pending' => [
                'user_id'  => $user->id,
                'token'    => $verification->token,
            ],
        ]);

        try {
            Mail::to($user->email)->send(new LoginVerificationCodeMail($verification));
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.login.verify');
    }

    public function showAdminVerify(Request $request)
    {
        $pending = session('admin_login_pending');

        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'Your session expired. Please sign in again.');
        }

        $user = User::find($pending['user_id']);

        if (! $user) {
            $request->session()->forget('admin_login_pending');
            return redirect()->route('admin.login')->with('error', 'User not found. Please sign in again.');
        }

        return Inertia::render('Auth/AdminVerifyCode', [
            'email'  => $this->maskEmail($user->email),
        ]);
    }

    public function adminVerify(Request $request)
    {
        $pending = session('admin_login_pending');

        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'Your session expired. Please sign in again.');
        }

        $validated = $request->validate([
            'code' => InputRules::otp(),
        ]);

        $verification = LoginVerificationCode::where('token', $pending['token'])
            ->where('user_id', $pending['user_id'])
            ->first();

        if (! $verification || ! $verification->isValid()) {
            return back()->withErrors(['code' => 'This code has expired. Please request a new one.']);
        }

        if (! hash_equals($verification->code, $validated['code'])) {
            return back()->withErrors(['code' => 'The code you entered is incorrect.']);
        }

        $verification->update(['verified_at' => now()]);

        $user = User::findOrFail($pending['user_id']);

        Auth::login($user, false); // No remember me for admin
        $request->session()->regenerate();
        $request->session()->forget('admin_login_pending');

        AuditLogger::log([
            'action'      => 'LOGIN',
            'module'      => 'AUTHENTICATION',
            'description' => 'Admin logged in successfully',
        ]);

        return Inertia::location('/admin');
    }

    public function adminResendCode(Request $request)
    {
        $pending = session('admin_login_pending');

        if (! $pending) {
            return redirect()->route('admin.login')->with('error', 'Your session expired. Please sign in again.');
        }

        $user = User::find($pending['user_id']);

        if (! $user) {
            $request->session()->forget('admin_login_pending');
            return redirect()->route('admin.login');
        }

        $verification = LoginVerificationCode::generateFor($user);

        session([
            'admin_login_pending' => [
                ...$pending,
                'token' => $verification->token,
            ],
        ]);

        try {
            Mail::to($user->email)->send(new LoginVerificationCodeMail($verification));
        } catch (\Throwable $e) {
            report($e);
            return back()->with('error', 'Could not send a new code. Please try again.');
        }

        return back()->with('success', 'A new code has been sent to your email.');
    }

    public function adminCancelVerification(Request $request)
    {
        $request->session()->forget('admin_login_pending');
        return redirect()->route('admin.login');
    }

    private function redirectAfterLogin(User $user)
    {
        if ($user->isAdmin()) {
            Auth::logout();
            session()->flash('error', 'Please use the Administrator login page.');
            return Inertia::location('/admin/login');
        }

        $hasPersonal = $user->personalInformation()->exists();
        $hasIdentity = $user->identityVerification()->exists();

        if ($hasPersonal && $hasIdentity) {
            return Inertia::location('/tenants');
        }

        return Inertia::location('/personal-information');
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email, 2);
        $len = mb_strlen($local);

        if ($len <= 2) {
            $masked = $local[0] . str_repeat('*', max(1, $len - 1));
        } else {
            $masked = $local[0] . str_repeat('*', $len - 2) . $local[$len - 1];
        }

        return $masked . '@' . $domain;
    }

    // ============ SIGNUP ============
    public function showSignup()
    {
        return Inertia::render('Auth/Signup');
    }

    public function signup(Request $request)
    {
        $validated = $request->validate([
            'fullname' => InputRules::name(),
            'email'    => [...InputRules::email(), 'unique:users,email'],
            'phone'    => InputRules::phone(),
            'password' => InputRules::newPassword(),
            'terms'    => ['accepted'],
        ], [
            'terms.accepted' => 'Please agree to the Terms and Conditions to continue.',
        ]);

        // No account yet — only a draft. The user is created when onboarding
        // (personal info + identity verification) is finished.
        PendingSignup::start([
            'source'        => 'form',
            'name'          => $validated['fullname'],
            'email'         => $validated['email'],
            'phone'         => $validated['phone'],
            'password_hash' => Hash::make($validated['password']),
        ]);
        $request->session()->regenerate();

        return redirect()->route('personal-information');
    }

    /** Leave sign-up before finishing: nothing was saved, so just drop the draft. */
    public function cancelSignup(Request $request)
    {
        PendingSignup::discard();

        return redirect()->route('signup')->with('status', 'Sign-up cancelled. No account was created.');
    }

    /** Preview of a photo uploaded during onboarding (still private until sign-up finishes). */
    public function pendingSignupFile(string $field)
    {
        abort_unless(in_array($field, ['profile'], true), 404);
        $path = PendingSignup::filePath($field);
        abort_unless($path, 404);

        return response()->file($path, ['Cache-Control' => 'private, no-store']);
    }

    // ============ LOGOUT ============
    public function logout(Request $request)
    {
        // An unfinished sign-up isn't an account — just drop the draft and its uploads
        PendingSignup::discard();

        $user = Auth::user();

        $wasAdmin = $user?->role === 'admin';

        if (! $wasAdmin) {
            $referer = $request->headers->get('referer', '');
            $wasAdmin = str_contains($referer, '/admin');
        }

        if ($user) {
            AuditLogger::log([
                'action'      => 'LOGOUT',
                'module'      => 'AUTHENTICATION',
                'description' => ucfirst($user->role) . ' logged out',
            ]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectTo = $wasAdmin
            ? route('admin.login')
            : route('landing');

        $antiCache = [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => 'Sat, 01 Jan 2000 00:00:00 GMT',
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'success'     => true,
                'redirect_to' => $redirectTo,
            ], 200, $antiCache);
        }

        return redirect($redirectTo)->withHeaders($antiCache);
    }

    // ============ PASSWORD RESET ============
    public function showForgotPassword()
    {
        return Inertia::render('Auth/ForgotPassword', [
            'flash' => [
                'success' => session('success'),
                'error'   => session('error'),
            ],
        ]);
    }

    public function sendPasswordResetLink(Request $request)
    {
        $validated = $request->validate([
            'email' => InputRules::email(),
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user) {
            return back()->withErrors([
                'email' => 'We could not find an account associated with this email address.',
            ])->onlyInput('email');
        }

        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token'      => Hash::make($token),
                'created_at' => now(),
            ]
        );

        $resetUrl = url('/password/reset/' . $token)
            . '?email=' . urlencode($user->email);

        try {
            Mail::to($user->email)->send(
                new PasswordResetMail($user, $token, $resetUrl, 60)
            );
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors([
                'email' => 'We are currently unable to send the reset email. Please try again later.',
            ])->onlyInput('email');
        }

        AuditLogger::log([
            'action'       => 'SUBMIT',
            'module'       => 'AUTHENTICATION',
            'description'  => 'Password reset requested for ' . $user->email,
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return back()->with(
            'success',
            'A secure password reset link has been sent to your email address.'
        );
    }

    public function showResetPassword(Request $request, string $token)
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->query('email', ''),
            'flash' => [
                'error' => session('error'),
            ],
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'email'    => InputRules::email(),
            'token'    => ['required', 'string', 'max:255'],
            'password' => InputRules::newPassword(),
        ]);

        $record = DB::table('password_reset_tokens')
            ->where('email', $validated['email'])
            ->first();

        if (! $record) {
            return back()->withErrors([
                'email' => 'This password reset link is invalid or has expired.',
            ]);
        }

        if (now()->diffInMinutes($record->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();
            return back()->withErrors([
                'email' => 'This password reset link has expired. Please request a new one.',
            ]);
        }

        if (! Hash::check($validated['token'], $record->token)) {
            return back()->withErrors([
                'email' => 'This password reset link is invalid.',
            ]);
        }

        $user = User::where('email', $validated['email'])->first();
        if (! $user) {
            return back()->withErrors([
                'email' => 'We could not find an account with that email.',
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();

        AuditLogger::log([
            'action'       => 'UPDATE',
            'module'       => 'AUTHENTICATION',
            'description'  => 'Password reset completed for ' . $user->email,
            'subject_type' => User::class,
            'subject_id'   => $user->id,
        ]);

        return redirect()
            ->route('login')
            ->with('success', 'Your password has been reset. You can now log in.');
    }

    // ============ ONBOARDING ============
    //
    // Two kinds of visitors reach these steps:
    //   • a PENDING sign-up (no account yet) — data stays in the session draft
    //     and the account is created on the final step (PendingSignup);
    //   • a logged-in user created before this flow existed who never
    //     finished onboarding — saved directly, as before.

    public function showPersonalInformation()
    {
        if ($draft = PendingSignup::get()) {
            $p = $draft['personal'] ?? [];
            return Inertia::render('Onboarding/PersonalInformation', [
                'user'         => ['name' => $draft['name'], 'email' => $draft['email'], 'phone' => $draft['phone']],
                'personalInfo' => $p ? [
                    'full_name'        => $p['full_name'],
                    'email'            => $p['email'],
                    'contact_number'   => $p['contact_number'],
                    'current_address'  => $p['current_address'],
                    'emergency_name'   => $p['emergency_name'],
                    'emergency_number' => $p['emergency_number'],
                ] : null,
                'profilePreviewUrl' => ! empty($p['profile_picture']) ? route('signup.file', 'profile') . '?v=' . md5($p['profile_picture']) : null,
                'pendingSignup'     => true,
            ]);
        }

        /** @var User $user */
        $user = Auth::user();
        return Inertia::render('Onboarding/PersonalInformation', [
            'user'          => $user,
            'personalInfo'  => $user->personalInformation,
            'pendingSignup' => false,
        ]);
    }

    public function storePersonalInformation(Request $request)
    {
        $validated = $request->validate([
            'fullname'         => InputRules::name(),
            'email'            => InputRules::email(),
            'contact_number'   => InputRules::phone(),
            'current_address'  => InputRules::text(InputRules::ADDRESS, false),
            'emergency_name'   => InputRules::name(),
            'emergency_number' => InputRules::phone(),
            'profile_picture'  => InputRules::image(false, InputRules::AVATAR_KB),
        ]);

        $fields = [
            'full_name'        => $validated['fullname'],
            'email'            => $validated['email'],
            'contact_number'   => $validated['contact_number'],
            'current_address'  => $validated['current_address'] ?? null,
            'emergency_name'   => $validated['emergency_name'],
            'emergency_number' => $validated['emergency_number'],
        ];

        // Pending sign-up → keep it in the draft; still no account.
        if (PendingSignup::exists()) {
            PendingSignup::savePersonal($fields, $request->file('profile_picture'));
            return redirect()->route('identity-verification');
        }

        /** @var User $user */
        $user = Auth::user();
        $existing = $user->personalInformation;

        $hasChanges = ! $existing || $request->hasFile('profile_picture');
        if (! $hasChanges) {
            foreach ($fields as $field => $value) {
                if ((string) $existing->$field !== (string) $value) {
                    $hasChanges = true;
                    break;
                }
            }
        }

        $profilePath = $existing?->profile_picture;
        if ($request->hasFile('profile_picture')) {
            $profilePath = $request->file('profile_picture')->store('profiles/' . $user->id, 'public');
        }

        PersonalInformation::updateOrCreate(['user_id' => $user->id], $fields + ['profile_picture' => $profilePath]);

        $user->update([
            'name'  => $validated['fullname'],
            'phone' => $validated['contact_number'],
        ]);

        if ($hasChanges) {
            AuditLogger::log([
                'action'       => 'UPDATE',
                'module'       => 'TENANTS',
                'description'  => 'Completed personal information for ' . $user->name,
                'subject_type' => User::class,
                'subject_id'   => $user->id,
            ]);
        }

        return redirect()->route('identity-verification');
    }

    public function showIdentityVerification()
    {
        if (PendingSignup::exists()) {
            // ID photos are only submitted with this final step, never stored half-way
            return Inertia::render('Onboarding/IdentityVerification', [
                'identity'      => null,
                'pendingSignup' => true,
            ]);
        }

        /** @var User $user */
        $user = Auth::user();
        return Inertia::render('Onboarding/IdentityVerification', [
            'identity'      => $user->identityVerification,
            'pendingSignup' => false,
        ]);
    }

    public function storeIdentityVerification(Request $request)
    {
        $pending = PendingSignup::exists();
        /** @var User|null $user */
        $user = $pending ? null : Auth::user();
        $existing = $user?->identityVerification;

        $validated = $request->validate([
            'id_type'                => ['required', 'string', \Illuminate\Validation\Rule::in(self::ID_TYPES)],
            'id_front'               => InputRules::image(true), // must be the scanned photo
            // Selfie holding the ID: required (an earlier one on file counts)
            'id_back'                => InputRules::image(! $existing?->id_back),
            'verification_agreement' => ['accepted'],
        ], [
            'id_back.required' => 'Please upload a selfie of you holding your ID.',
        ]);

        // Only an ID the scanner verified is accepted, and only for the exact
        // photo and ID type it checked (see IdScanResult)
        $scan = IdScanResult::for($validated['id_type'], $request->file('id_front'));
        if (($scan['status'] ?? null) !== 'verified') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'id_front' => 'Your ID could not be verified. Please scan it again before continuing.',
            ]);
        }

        // ── Pending sign-up: THIS is where the account is created ──
        if ($pending) {
            $draft = PendingSignup::get();
            $user = PendingSignup::complete($validated['id_type'], $request->file('id_front'), $request->file('id_back'), $scan);
            IdScanResult::forget();

            Auth::login($user);
            $request->session()->regenerate();

            AuditLogger::log([
                'action'       => 'CREATE',
                'module'       => 'TENANTS',
                'description'  => 'New tenant account created after completing onboarding'
                    . ($draft['source'] === 'google' ? ' (Google)' : '') . ': ' . $user->email,
                'subject_type' => User::class,
                'subject_id'   => $user->id,
            ]);

            $this->sendWelcomeEmail($user);

            return Inertia::location('/tenants');
        }

        // ── Legacy account finishing onboarding ──
        $hasChanges = ! $existing
            || $existing->id_type !== $validated['id_type']
            || $request->hasFile('id_front') || $request->hasFile('id_back');

        // ID photo: not kept once the scanner verified it (RA 10173)
        if ($existing?->id_front) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($existing->id_front);
        }
        $frontPath = IdScanResult::keepPhotos($scan)
            ? $request->file('id_front')->store('ids/' . $user->id, 'public')
            : null;

        // Selfie with the ID (required): kept so an admin can see
        // the person matches the ID
        $backPath = $existing?->id_back;
        if ($request->hasFile('id_back')) {
            if ($backPath) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($backPath);
            }
            $backPath = $request->file('id_back')->store('ids/' . $user->id, 'public');
        }

        $verification = IdentityVerification::updateOrCreate(
            ['user_id' => $user->id],
            [
                'id_type'  => $validated['id_type'],
                'id_front' => $frontPath,
                'id_back'  => $backPath,
            ] + IdScanResult::attributes($scan)
        );
        IdScanResult::forget();

        if ($hasChanges) {
            AuditLogger::log([
                'action'       => 'SUBMIT',
                'module'       => 'TENANTS',
                'description'  => 'Submitted identity verification (' . $validated['id_type'] . ')',
                'subject_type' => IdentityVerification::class,
                'subject_id'   => $verification->id,
            ]);
        }

        return Inertia::location('/tenants');
    }

    // ============ HELPERS ============
    private function sendWelcomeEmail(User $user): void
    {
        try {
            Mail::to($user->email)->send(new AccountRegisteredMail($user));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}