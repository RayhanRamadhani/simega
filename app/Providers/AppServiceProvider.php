<?php

namespace App\Providers;

use App\Models\Task;
use Illuminate\Support\ServiceProvider;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\RateLimiter as FacadesRateLimiter;
use Illuminate\Cache\RateLimiting\Limit;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set timezone carbon
        Carbon::setLocale('id');
        config(['app.locale' => 'id']);
        date_default_timezone_set('Asia/Jakarta');
        Carbon::setToStringFormat('d F Y H:i:s');

        VerifyEmail::toMailUsing(function (object $notifiable, string $url) {
            return (new MailMessage)
                ->subject('Verify Email Address')
                ->line('Click the button below to verify your email address.')
                ->action('Verify Email Address', $url);
        });

        View::composer('layouts.app', function ($view) {
            $tasks = Task::where('userid', auth()->id())->latest()->take(5)->get();
            $view->with('tasks', $tasks);

            if (Auth::check()) {
                $user = Auth::user();
                $isexxpired = Carbon::now();
                $isuserexpired = $user->package_expired_at;

                $view->with('isexxpired', $isexxpired)
                    ->with('isuserexpired', $isuserexpired);

                // Pindahkan logic update tier ke sini (bukan di view)
                if ($isuserexpired && $isexxpired > $isuserexpired) {
                    $user->tier = 'FREE';
                    $user->package_expired_at = null;
                    $user->ischatting = 3;
                    $user->save();
                }
                
                // Reset kuota chat jika sudah berganti hari
                $this->checkAndResetChatQuota($user);
            }
        });

        FacadesRateLimiter::for('api', function (Request $request) {
            // Pengguna terautentikasi mendapat limit lebih tinggi
            if ($request->user()) {
                // Tier PRO mendapat limit lebih tinggi
                if ($request->user()->tier === 'PRO') {
                    return Limit::perMinute(120)->by($request->user()->id);
                }
                
                return Limit::perMinute(60)->by($request->user()->id);
            }
            
            // Limit lebih rendah untuk pengguna tidak terautentikasi (berbasis IP)
            return Limit::perMinute(10)->by($request->ip());
        });
    }
    
    /**
     * Periksa dan reset kuota chat jika perlu
     */
    private function checkAndResetChatQuota($user)
    {
        if ($user->tier === 'FREE') {
            // Ambil tanggal terakhir reset
            $lastReset = DB::table('chat_quota_resets')
                ->where('user_id', $user->id)
                ->value('last_reset_date');
            
            $today = Carbon::now()->startOfDay();
            
            // Jika belum pernah reset atau reset terakhir bukan hari ini
            if (!$lastReset || Carbon::parse($lastReset)->startOfDay()->lt($today)) {
                // Reset kuota chat
                $user->ischatting = 3;
                $user->save();
                
                // Update tanggal reset
                DB::table('chat_quota_resets')
                    ->updateOrInsert(
                        ['user_id' => $user->id],
                        ['last_reset_date' => $today]
                    );
            }
        }
    }
}
