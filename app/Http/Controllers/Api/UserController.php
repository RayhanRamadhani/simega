<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $users = User::all();
        return response()->json([
            'status' => true,
            'message' => 'Users retrieved successfully',
            'data' => $users
        ]);
    }

    /**
     * Store a newly created resource in storage (register).
     */
    public function store(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users'],
            'password' => ['required', 'min:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Registration failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Generate username dari firstname dan lastname (sesuai dengan AuthController web)
        $combinedName = $request->firstname . $request->lastname;
        $username = Str::lower(
            Str::replace(' ', '', $combinedName)
        ) . random_int(100, 999);

        // Pastikan username unik
        while (User::where('username', $username)->exists()) {
            $username = Str::lower(
                Str::replace(' ', '', $combinedName)
            ) . random_int(100, 999);
        }

        // Create user with proper data
        $user = User::create([
            'firstname' => $request->firstname,
            'lastname' => $request->lastname,
            'username' => $username, // Username yang sudah dibersihkan
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'otp' => random_int(100000, 999999),
            'otp_expired_at' => Carbon::now()->addMinutes(5),
            'role' => 'user',
            'tier' => 'FREE',
            'photo' => 'images/bb.png',
            'ischatting' => 3, // Sesuaikan dengan default chat quota
        ]);

        // Generate token for API authentication
        try {
            $token = $user->createToken('auth_token')->plainTextToken;
            // Kirim email OTP dengan passing user object
            \Mail::to($user->email)->send(new \App\Mail\SendEmail($user));

            return response()->json([
                'status' => true,
                'message' => 'User registered successfully, check your email for OTP',
                'data' => $user,
                'access_token' => $token,
                'token_type' => 'Bearer'
            ], 201);
        } catch (\Exception $e) {
            \Log::error('Registration error: ' . $e->getMessage());
            
            return response()->json([
                'status' => true,
                'message' => 'User registered but token could not be generated: ' . $e->getMessage(),
                'data' => $user->toArray() // Gunakan toArray() untuk menghindari masalah serializasi
            ], 201);
        }
    }

    /**
     * Login user and generate token
     */
    public function login(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'login' => ['required'], // Username or email
            'password' => ['required']
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Login failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Determine if login field is email or username
        $loginField = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $credentials = [
            $loginField => $request->login,
            'password' => $request->password
        ];

        if (!Auth::attempt($credentials)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid credentials',
            ], 401);
        }

        $user = $request->user();
        
        // Check if email is verified
        if ($user->email_verified_at === null) {
            // Create a new token anyway
            $token = $user->createToken('auth_token')->plainTextToken;
            
            return response()->json([
                'status' => false,
                'message' => 'Email not verified',
                'data' => [
                    'user' => $user,
                    'requires_verification' => true
                ],
                'access_token' => $token,
                'token_type' => 'Bearer'
            ], 401); // Lebih standar untuk autentikasi gagal
        }
        
        // Check package expiry
        $now = Carbon::now();
        if ($user->package_expired_at && $now > $user->package_expired_at) {
            $user->tier = 'FREE';
            $user->package_expired_at = null;
            $user->ischatting = 3;
            $user->save();
        }

        // Create token for API access
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => true,
            'message' => 'Login successful',
            'data' => $user,
            'access_token' => $token,
            'token_type' => 'Bearer'
        ], 200);
    }

    /**
     * Verify user OTP code
     */
    public function verifyOtp(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'otp' => 'required|numeric|digits:6',
            'email' => 'required|email', // Tambahkan parameter email
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Verification failed',
                'errors' => $validator->errors(),
            ], 422);
        }
        
        // Cari user berdasarkan email
        $user = User::where('email', $request->email)->first();
        
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found',
            ], 404);
        }

        if (Carbon::now()->isAfter($user->otp_expired_at)) {
            return response()->json([
                'status' => false,
                'message' => 'OTP has expired',
            ], 400);
        }

        if ($user->otp != $request->otp) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid OTP',
            ], 400);
        }

        // Update user data
        $user->email_verified_at = Carbon::now();
        $user->otp = null;
        $user->otp_expired_at = null;
        $user->tier = 'FREE';
        
        // Regenerate username
        $combinedName = $user->firstname . $user->lastname;
        $user->username = Str::lower(
            Str::replace(' ', '', $combinedName)
        ) . random_int(100, 999);
        
        $user->ischatting = 3;
        
        // Save dengan try-catch untuk memastikan tersimpan
        try {
            $user->save();
            
            // Generate token baru setelah verifikasi berhasil
            $token = $user->createToken('auth_token')->plainTextToken;
            
            return response()->json([
                'status' => true,
                'message' => 'Email verified successfully',
                'data' => $user,
                'access_token' => $token,
                'token_type' => 'Bearer'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to verify email: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Resend OTP to user (API version)
     */
    public function resendOtp(Request $request)
    {
        // Validasi parameter
        $validator = \Validator::make($request->all(), [
            'email' => 'required_without:token|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            // Cari user berdasarkan token atau email
            if ($request->user()) {
                $user = $request->user();
            } else {
                $user = User::where('email', $request->email)->first();
                
                if (!$user) {
                    return response()->json([
                        'status' => false,
                        'message' => 'User not found',
                    ], 404);
                }
            }
            
            // Generate OTP baru
            $user->otp = random_int(100000, 999999);
            $user->otp_expired_at = Carbon::now()->addMinutes(5);
            $user->save();
            
            // Kirim email OTP dengan passing user object
            \Mail::to($user->email)->send(new \App\Mail\SendEmail($user));
            
            // Untuk API, kembalikan respons JSON
            return response()->json([
                'status' => true,
                'message' => 'OTP resent successfully. Please check your email.',
                'data' => [
                    'otp' => config('app.debug') ? $user->otp : null, // Hanya tampilkan di mode debug
                    'expires_at' => $user->otp_expired_at,
                    'email' => $user->email
                ]
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Failed to resend OTP: ' . $e->getMessage());
            
            return response()->json([
                'status' => false,
                'message' => 'Failed to resend OTP',
                'error' => config('app.debug') ? $e->getMessage() : 'An error occurred'
            ], 500);
        }
    }

    /**
     * Logout user (revoke token)
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => true,
            'message' => 'Successfully logged out',
        ], 200);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $task)
    {
        $task = Task::where('idtask', $task)
            ->where('userid', $request->user()->id)
            ->first();
        
        if (!$task) {
            return response()->json([
                'status' => false,
                'message' => 'Task not found',
            ], 404);
        }

        return response()->json([
            'status' => true,
            'message' => 'Task retrieved successfully',
            'data' => $task
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = User::find($id);
        
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found',
            ], 404);
        }

        $validator = \Validator::make($request->all(), [
            'firstname' => ['sometimes', 'string', 'max:255'],
            'lastname' => ['sometimes', 'string', 'max:255'],
            'username' => ['sometimes', 'string', 'max:255', Rule::unique('users')->ignore($id)],
            'email' => ['sometimes', 'email', Rule::unique('users')->ignore($id)],
            'password' => ['sometimes', 'min:6'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Update failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        
        // Hash password if it's being updated
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $user->update($data);

        return response()->json([
            'status' => true,
            'message' => 'User updated successfully',
            'data' => $user
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $user = User::find($id);
        
        if (!$user) {
            return response()->json([
                'status' => false,
                'message' => 'User not found',
            ], 404);
        }

        $user->delete();

        return response()->json([
            'status' => true,
            'message' => 'User deleted successfully',
        ], 200);
    }
}
