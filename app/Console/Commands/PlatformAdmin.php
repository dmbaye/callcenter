<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Platform admins run the platform itself (trunk, carrier settings), above
 * the owners of each team. Granted from the server only.
 */
class PlatformAdmin extends Command
{
    protected $signature = 'platform:admin
                            {email : Email of the user}
                            {--revoke : Remove the platform admin right}';

    protected $description = 'Grant or revoke the platform admin right (Administration → Plateforme)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($this->option('revoke')) {
            if ($user === null) {
                $this->error('No user with this email.');

                return self::FAILURE;
            }

            $user->forceFill(['is_platform_admin' => false])->save();
            $this->info("{$user->email} is no longer a platform admin.");

            return self::SUCCESS;
        }

        if ($user === null) {
            $name = trim((string) $this->ask('Name for the new platform admin'));
            $password = (string) $this->secret('Password for the new platform admin');
            $confirmation = (string) $this->secret('Confirm password');

            $validator = Validator::make([
                'name' => $name,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ], [
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }

            $user = User::query()->forceCreate([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
                'is_platform_admin' => true,
            ]);

            $this->info("{$user->email} created and granted platform admin access.");

            return self::SUCCESS;
        }

        $user->forceFill(['is_platform_admin' => true])->save();
        $this->info("{$user->email} is now a platform admin.");

        return self::SUCCESS;
    }
}
