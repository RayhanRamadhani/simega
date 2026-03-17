<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class CheckPackageExpiry
{
    public function handle($request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();
            $now = Carbon::now();
            
            // Periksa package expired
            if ($user->package_expired_at > $user->package_expired_at && $now) {

                
                // Ubah tier ke FREE
                $user->tier = 'FREE';
                $user->package_expired_at = null;
                $user->ischatting = 3;
                $user->save();
            }
        }
        
        return $next($request);
    }
}