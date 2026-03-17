<?php

namespace App\Console\Commands;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CheckExpiredPackages extends Command
{
    protected $signature = 'packages:check-expired';
    protected $description = 'Check and update expired packages';

    public function handle()
    {
        $this->info('Checking expired packages...');
        
        $users = User::whereNotNull('package_expired_at')->get();
        $now = Carbon::now();
        $count = 0;
        
        foreach ($users as $user) {
            if ($now > $user->package_expired_at) {
                $user->tier = 'FREE';
                $user->package_expired_at = null;
                $user->ischatting = 3;
                $user->save();
                $count++;
            }
        }
        
        $this->info("Updated $count expired packages");
        return 0;
    }
}