<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class ResetChatQuota extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chat:reset-quota';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Reset chat quota to 3 for FREE users';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $affected = User::where('tier', 'FREE')
            ->update(['ischatting' => 3]);
        
        Log::info("Chat quota reset complete. {$affected} users affected.");
        $this->info("Chat quota has been reset for {$affected} FREE users");
        
        return 0;
    }
}