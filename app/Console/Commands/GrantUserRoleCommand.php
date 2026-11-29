<?php

namespace App\Console\Commands;

use App\Auth\GrantRole;
use App\Enums\AppRole;
use App\Exceptions\ApiException;
use App\Exceptions\InvalidPhoneNumber;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;

class GrantUserRoleCommand extends Command
{
    protected $signature = 'user:grant-role {phone} {role : cook, driver, support, or admin}';

    protected $description = 'Grant a role to the active account for a phone';

    public function handle(GrantRole $roles): int
    {
        try {
            $phone = PhoneNumber::normalize((string) $this->argument('phone'));
        } catch (InvalidPhoneNumber) {
            $this->error('That phone number is invalid.');

            return self::FAILURE;
        }

        $role = AppRole::tryFrom((string) $this->argument('role'));

        if ($role === null || $role === AppRole::Customer) {
            $this->error('Role must be cook, driver, support, or admin.');

            return self::FAILURE;
        }

        $user = User::query()->where('phone', $phone)->first();

        if ($user === null) {
            $this->error('No active account uses that phone.');

            return self::FAILURE;
        }

        try {
            $roles->grant(null, $user, $role);
        } catch (ApiException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Granted {$role->value} to {$user->public_id}.");

        return self::SUCCESS;
    }
}
