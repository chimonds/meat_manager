<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Creates an administrator account, or makes an existing account an administrator. */
class MakeAdmin extends Command
{
    protected $signature = 'butchery:admin {email} {--name=}';

    protected $description = 'Create a Butchery log administrator (asks for the password)';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }
        $user = User::where('email', $email)->first();
        $name = $this->option('name') ?: ($user->name ?? $this->ask('Full name'));
        $password = $this->secret($user ? 'New password (leave empty to keep the current one)' : 'Password (at least 8 characters)');
        if (! $user && strlen((string) $password) < 8) {
            $this->error('The password must be at least 8 characters.');

            return self::FAILURE;
        }
        if ($password !== null && $password !== '') {
            if (strlen($password) < 8) {
                $this->error('The password must be at least 8 characters.');

                return self::FAILURE;
            }
            if ($this->secret('Type the password again') !== $password) {
                $this->error('The passwords do not match.');

                return self::FAILURE;
            }
        }
        $user ??= new User(['email' => $email]);
        $user->name = $name;
        if ($password !== null && $password !== '') {
            $user->password = $password;
        }
        $user->forceFill(['is_admin' => true, 'active' => true])->save();
        $this->info("{$user->name} <{$user->email}> is an administrator.");

        return self::SUCCESS;
    }
}
