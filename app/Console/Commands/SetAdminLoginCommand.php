<?php

namespace App\Console\Commands;

use App\Auth\SetAdminLogin;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidPhoneNumber;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

class SetAdminLoginCommand extends Command
{
    protected $signature = 'admin:set-login {phone} {username} {--password= : Admin panel password, 8 to 72 characters}';

    protected $description = 'Set the username and password for an existing admin account';

    public function handle(SetAdminLogin $logins): int
    {
        try {
            $phone = PhoneNumber::normalize((string) $this->argument('phone'));
        } catch (InvalidPhoneNumber) {
            $this->error('That phone number is invalid.');

            return self::FAILURE;
        }

        $user = User::query()->where('phone', $phone)->first();

        if ($user === null) {
            $this->error('No active account uses that phone.');

            return self::FAILURE;
        }

        $password = $this->option('password');

        if (! is_string($password) || $password === '') {
            $password = (string) $this->secret('Password');
        }

        try {
            $credential = $logins->set($user, (string) $this->argument('username'), $password);
        } catch (ApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Admin login {$credential->username} is set for {$user->public_id}.");

        return self::SUCCESS;
    }
}
