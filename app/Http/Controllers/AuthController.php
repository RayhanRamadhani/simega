<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use App\Models\User;

class AuthController extends Controller
{
    function login() {
        return view('login');
    }

    function authenticate(Request $request)
    {
        $request->validate([
            'login' => ['required'],
            'password' => ['required']
        ]);

        $loginField = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $credentials = [
            $loginField => $request->login,
            'password' => $request->password
        ];

        $remember = $request->has('remember');

        if (Auth::attempt($credentials, $remember)) {
            $request->session()->regenerate();
            $user = Auth::user();
            if ($user->role === 'admin') {
                return redirect()->intended('/admin/dashboard');
            } else if ($user->role === 'user') {
                if ($user->email_verified_at === null) {
                    return redirect()->route('send-email')->with('error', 'Kode OTP sudah dikirim, silakan cek email Anda.');
                } 
                else {
                    return redirect()->intended('dashboard');
                }
            }
        } else {
            return back()->withErrors([
                'login' => 'Email/Username atau password salah',
            ])->onlyInput('login');
        }
    }

    function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        return redirect('login');
    }

    function register()
    {
        return view('register');
    }

    function store(Request $request)
    {
        $request->validate([
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'min:6'],
        ]);

        $combinedName = $request->firstname . $request->lastname;
        $username = Str::lower(
            Str::replace(' ', '', $combinedName)
        ) . random_int(100, 999);

        while (User::where('username', $username)->exists()) {
            $username = Str::lower(
                Str::replace(' ', '', $combinedName)
            ) . random_int(100, 999);
        }

        $user = User::create([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'username' => $username,
            'email' => $request->email,
            'email_expired_at' => null,
            'password' => Hash::make($request->password),
            'otp' => random_int(100000, 999999),
            'otp_expired_at' => Carbon::now()->addMinutes(5),
            'role' => 'user',
        ]);

        Auth::login($user);

        if (is_null($user->email_verified_at)) {
            return redirect()->route('send-email');
        }

        return redirect()->route('dashboard');
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'otp' => 'required|numeric|digits:6',
        ]);

        $user = Auth::user();

        if (Carbon::now()->isAfter($user->otp_expired_at)) {
            return back()->withErrors(['otp' => 'Yah, kode OTPnya udah kadaluarsa nih. Coba kirim ulang kode OTPnya.']);
        }

        if ($user->otp != $request->otp) {
            return back()->withErrors(['otp' => 'Kode OTP tidak valid!']);
        }

        $user->email_verified_at = Carbon::now();
        $user->otp = null;
        $user->otp_expired_at = null;
        $user->tier = 'FREE';
        
        $combinedName = Auth::user()->firstname . Auth::user()->lastname;
        $user->username = Str::lower(
            Str::replace(' ', '', $combinedName)
        ) . random_int(100, 999);
        
        $user->photo = 'images/bb.png';
        $user->save();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Registrasi berhasil! Silahkan login dengan akun yang telah Kamu buat.');
    }

    public function resendOtp(Request $request)
    {
        $user = Auth::user();

        $user->otp = random_int(100000, 999999);
        $user->otp_expired_at = Carbon::now()->addMinutes(5);
        $user->save();

        // Kirim email OTP dengan passing user object
        \Mail::to($user->email)->send(new \App\Mail\SendEmail($user));

        return redirect()->route('verify-email')
            ->with('success', 'Kirim ulang kode OTP berhasil! Cek kode OTP yang baru.');
    }
}
