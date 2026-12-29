<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Identity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Sign in and sign up share one page; the tab shown follows the address (/login or /register). */
    public function showLogin(): View
    {
        return view('auth.access', ['tab' => 'login']);
    }

    /** Sign in with either an email address or a MyKad number. */
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255'],
        ], ['login.required' => 'Enter your email or IC number.']);

        $login = trim($data['login']);
        $ic = Identity::normaliseIc($login);
        $field = preg_match(Identity::IC_PATTERN, $ic) ? 'user_id' : (str_contains($login, '@') ? 'email' : null);

        if (! $field) {
            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'Enter an email address, or a 12-digit IC number such as 900101-04-5123.']);
        }

       $credentials = [
    $field => $field === 'user_id' ? $ic : strtolower($login),
    'password' => $data['password'],
    'deleted_at' => null,
];

if (! Auth::attempt($credentials)) {

    $attemptedUser = DB::connection('users')
        ->table('USERS')
        ->where($field, $field === 'user_id' ? $ic : strtolower($login))
        ->whereNull('deleted_at')
        ->first();

    Audit::log(
        'Failed sign-in',
        'User Management',
        $attemptedUser?->user_id,
        'Failed login attempt for '.$login,
        $attemptedUser?->user_id
    );

            return back()->withInput($request->only('login'))
                ->withErrors(['login' => 'That email or IC number and password do not match an account.']);
        }

        $user = Auth::user();
        if ($user->account_status !== 'Active') {
            Audit::log('Blocked sign-in', 'User Management', $user->user_id, "Account is {$user->account_status}", $user->user_id);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withInput($request->only('login'))->withErrors([
                'login' => $user->account_status === 'Suspended'
                    ? 'This account is suspended. Contact the RoadSafe IT officer to restore it.'
                    : 'This account is waiting for approval by the RoadSafe IT officer.',
            ]);
        }

        $request->session()->regenerate();
        Audit::log('Sign in', 'User Management', $user->user_id, 'Signed in with '.($field === 'user_id' ? 'IC number' : 'email'));
        
        // Force users with temporary passwords to change their password first.
if ($user->must_change_password) {
    return redirect()->route('password.change');
}

      // IT Officers always land on the Admin Dashboard after login.
if ($user->roleKey() === 'it') {
    $request->session()->forget('url.intended');

    return redirect()->route('it.dashboard');
}

// Other roles may return to their intended page.
$intended = $request->session()->pull('url.intended');

if ($intended && $this->roleCanOpen($user, $intended)) {
    return redirect()->to($intended);
}

return redirect()->route($user->homeRoute());
    }

    private function roleCanOpen(User $user, string $url): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $areas = [
            'police' => ['/police'],
            'senior_police' => ['/police'],
            'inspector' => ['/inspector'],
            'it' => ['/it'],
            'public' => ['/reports', '/my-reports'],
        ];

        foreach ($areas[$user->roleKey()] ?? [] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    public function showRegister(): View
    {
        return view('auth.access', ['tab' => 'register']);
    }

    /** Public sign-up. The IC number becomes the user ID. Staff accounts are added in the User database. */
    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'ic_number' => Identity::normaliseIc($request->input('ic_number')),
            'email' => strtolower(trim((string) $request->input('email'))),
            'phone_number' => Identity::normalisePhone($request->input('phone_number')),
        ]);

        $data = $request->validate([
            'full_name' => ['required', 'string', 'min:3', 'max:150', 'regex:'.Identity::NAME_PATTERN],
            'ic_number' => ['required', 'string', 'size:14', Identity::icRule(), 'unique:users.USERS,user_id'],
            'email' => ['required', 'string', 'max:150', 'email:rfc,dns', Identity::emailDomainRule(), 'unique:users.USERS,email'],
            'phone_number' => ['required', 'string', 'max:'.Identity::PHONE_MAX, 'regex:'.Identity::PHONE_PATTERN],
            // The same five rules the sign-up form ticks off as the person types.
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
        ], [
            'full_name.regex' => 'Use letters only in your name. Spaces and . \' / - @ are fine, e.g. Ahmad bin Ali or Rajesh a/l Kumar.',
            'full_name.min' => 'Enter your full name as on your IC.',
            'ic_number.size' => 'Enter the IC number as 12 digits, for example 900101-04-5123.',
            'ic_number.unique' => 'An account with this IC number already exists. Sign in instead.',
            'email.email' => 'Enter a real email address, for example yourname@gmail.com.',
            'email.unique' => 'An account with this email already exists. Sign in instead.',
            'phone_number.regex' => 'Enter a mobile number of 10 to 15 digits, for example 012-3456789.',
            'password.max' => 'The password can be at most 72 characters.',
        ]);

        
$db = DB::connection('users');

$user = $db->transaction(function () use ($data, $request, $db) {
    // Set audit information for the MySQL trigger.
    $db->statement(
        'SET @audit_user_id = ?, @audit_ip_address = ?',
        [null, $request->ip()]
    );

    try {
        return User::create([
            'user_id' => $data['ic_number'],
            'full_name' => preg_replace('/\s+/', ' ', trim($data['full_name'])),
            'email' => $data['email'],
            'password' => $data['password'],
            'phone_number' => $data['phone_number'],
            'account_status' => 'Active',
            'created_at' => now(),
            'role_id' => User::ROLE_PUBLIC,
        ]);
    } finally {
        // Prevent audit information from leaking into later queries.
        $db->statement(
            'SET @audit_user_id = NULL, @audit_ip_address = NULL'
        );
    }
});


        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('reports.create')->with('success', 'Account created. You can report an accident now.');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($id = Auth::id()) {
            Audit::log('Sign out', 'User Management', $id, 'Signed out');
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
    
    
public function showChangePassword()
{
    return view('auth.change-password');
}



    
public function updateFirstPassword(Request $request): RedirectResponse
{
    $request->validate([
        'password' => [
            'required',
            'string',
            'min:8',
            'confirmed',
            Password::min(8)->mixedCase()->numbers()->symbols(),
        ],
    ]);

    $user = Auth::user();
    $db = DB::connection('users');

    $db->transaction(function () use ($db, $user, $request) {
        $db->statement(
            'SET @audit_user_id = ?, @audit_ip_address = ?',
            [$user->user_id, $request->ip()]
        );

        try {
            $db->table('USERS')
                ->where('user_id', $user->user_id)
                ->update([
                    'password' => Hash::make($request->password),
                    'must_change_password' => false,
                ]);
        } finally {
            $db->statement(
                'SET @audit_user_id = NULL, @audit_ip_address = NULL'
            );
        }
    });

    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login')
        ->with('success', 'Password changed successfully. Please log in again.');
}
}