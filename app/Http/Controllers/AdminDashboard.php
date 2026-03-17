<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminDashboard extends Controller
{
    public function index()
    {
        $user = Auth::user();

        // Total pengguna terverifikasi
        $totalpengguna = User::where('role', 'user')
            ->whereNotNull('email_verified_at') // Hanya user terverifikasi
            ->count();

        // Total pengguna PRO yang valid
        $penggunapro = User::where('role', 'user')
            ->where('tier', 'PRO')
            ->whereNotNull('package_expired_at') // Pastikan paket belum expired
            ->where('package_expired_at', '>', now())
            ->count();

        // Definisikan awal minggu dengan jelas
        $startOfWeek = Carbon::now()->startOfWeek(Carbon::MONDAY);

        $penggunamendaftar = User::whereDate('created_at', '>=', $startOfWeek)
            ->where('role', 'user')
            ->whereNotNull('email_verified_at') // Hanya pengguna terverifikasi
            ->count();

        $pendaftarperhari = collect(range(0, 6))->map(function($day) {
            $date = Carbon::now()->startOfWeek(Carbon::MONDAY)->addDays($day);
            return User::whereDate('created_at', $date)
                ->where('role', 'user') // Filter hanya pengguna
                ->count();
        })->toArray();

        return view('admin.dashboard', compact(
            'user',
            'totalpengguna',
            'penggunapro',
            'penggunamendaftar',
            'pendaftarperhari'
        ));
    }
}
