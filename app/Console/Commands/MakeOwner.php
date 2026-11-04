<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeOwner extends Command
{
    protected $signature = 'maidora:make-owner {email} {--name=Owner}';

    protected $description = 'Create (or promote) the owner account for the Maidora admin';

    public function handle(): int
    {
        $email = $this->argument('email');
        $password = $this->secret('Password');

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => ['required', 'email'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::updateOrCreate(['email' => $email], [
            'name' => $this->option('name'),
            'password' => $password,
            'role' => UserRole::Owner,
            'email_verified_at' => now(),
        ]);

        $this->info("Owner account ready for {$email}.");

        return self::SUCCESS;
    }
}
