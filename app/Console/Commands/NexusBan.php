<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class NexusBan extends Command
{
    protected $signature = 'nexus:ban
        {username : The username of the account}
        {--unban : Lift the ban instead}';

    protected $description = 'Ban a user (they cannot log in and are signed out), or lift a ban with --unban';

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        $user = User::where('username', $username)->first();

        if (! $user) {
            $this->error("User '{$username}' not found.");

            return self::FAILURE;
        }

        $ban = ! $this->option('unban');

        if ($user->banned === $ban) {
            $this->info($ban ? "{$username} is already banned." : "{$username} is not banned.");

            return self::SUCCESS;
        }

        $user->banned = $ban;
        $user->save();

        Log::notice($ban ? "User banned: {$username}" : "User unbanned: {$username}");
        $this->info($ban ? "Banned {$username}." : "Lifted the ban on {$username}.");

        return self::SUCCESS;
    }
}
