<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('user:superadmin {email : Adres e-mail użytkownika} {--revoke : Odbierz rolę zamiast ją nadać}')]
#[Description('Nadaje (lub z --revoke odbiera) rolę superadmina użytkownikowi o podanym e-mailu')]
class SetUserSuperadmin extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $this->error("Nie znaleziono użytkownika o adresie {$email}.");

            return self::FAILURE;
        }

        $grant = ! $this->option('revoke');

        if ((bool) $user->is_superadmin === $grant) {
            $this->info($grant
                ? "{$user->name} jest już superadminem."
                : "{$user->name} nie jest superadminem.");

            return self::SUCCESS;
        }

        // Odbieranie roli ostatniemu superadminowi zablokowałoby panel — bez UI nie dałoby się jej odzyskać.
        if (! $grant && User::where('is_superadmin', true)->count() <= 1) {
            $this->error('Nie można odebrać roli ostatniemu superadminowi.');

            return self::FAILURE;
        }

        $user->forceFill(['is_superadmin' => $grant])->save();

        $this->info($grant
            ? "{$user->name} jest teraz superadminem."
            : "Odebrano rolę superadmina użytkownikowi {$user->name}.");

        return self::SUCCESS;
    }
}
