<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\ListTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $user_id = Auth::id();
        
        // Statistik dasar
        $totalTasks = Task::where('userid', $user_id)->count();
        $completedListTasks = ListTask::where('userid', $user_id)
            ->where('isdone', true)
            ->count();
        $totalListTasks = ListTask::where('userid', $user_id)->count();
        
        // Data untuk chart (7 hari terakhir)
        $chartData = [];
        $dayNames = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $dayShort = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

        // Ambil awal minggu ini (Senin)
        $startOfWeek = Carbon::now()->startOfWeek();

        // Inisialisasi array untuk menyimpan data per hari
        for ($i = 0; $i < 7; $i++) {
            $currentDay = (clone $startOfWeek)->addDays($i);
            $dayIndex = $currentDay->dayOfWeek - 1; // 0 = Senin, 6 = Minggu
            if ($dayIndex < 0) $dayIndex = 6; // Koreksi untuk Carbon yang menganggap 0 = Minggu

            // Ambil tugas untuk hari ini
            $dailyTasks = Task::where('userid', $user_id)
                ->whereDate('created_at', $currentDay->toDateString())
                ->get();

            // Ambil list tugas untuk hari ini
            $dailyListTasks = ListTask::where('userid', $user_id)
                ->whereDate('created_at', $currentDay->toDateString())
                ->get();

            // Hitung tugas dan yang selesai
            $totalDailyTasks = $dailyTasks->count();
            $completedDailyListTasks = $dailyListTasks->where('isdone', true)->count();

            $chartData[] = [
                'day' => $dayShort[$dayIndex],
                'dayFull' => $dayNames[$dayIndex],
                'date' => $currentDay->toDateString(),
                'total' => $totalDailyTasks,
                'completed' => $completedDailyListTasks
            ];
        }
        
        // Recent tasks
        $recentTasks = Task::where('userid', $user_id)
            ->latest()
            ->take(5)
            ->get();
            
        return response()->json([
            'status' => true,
            'message' => 'Dashboard data retrieved successfully',
            'data' => [
                'statistics' => [
                    'total_tasks' => $totalTasks,
                    'completed_list_tasks' => $completedListTasks,
                    'total_list_tasks' => $totalListTasks,
                    'remaining_list_tasks' => $totalListTasks - $completedListTasks
                ],
                'chart_data' => $chartData,
                'recent_tasks' => $recentTasks
            ]
        ]);
    }
}