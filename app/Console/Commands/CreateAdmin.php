<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * Production-safe admin provisioning. Seeders are demo-only and must never run
 * against production (CLAUDE.md guardrail), so this is how the first admin is
 * created on a live instance: `php artisan app:create-admin <email>`.
 *
 * Idempotent: promotes an existing user to admin, or creates a new one. Also
 * ensures the baseline pricing settings exist (never overwriting values the
 * admin has already set) so a fresh instance is coherent on first login. Run
 * it in a real terminal, the password is read interactively and never appears
 * in shell history or process args.
 */
class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {email? : The admin email address}';

    protected $description = 'Create or promote an admin user (production-safe, no demo data).';

    public function handle(): int
    {
        $email = (string) ($this->argument('email') ?: $this->ask('Admin email'));

        $validator = Validator::make(['email' => $email], ['email' => ['required', 'email']]);
        if ($validator->fails()) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }
        $email = strtolower(trim($email));

        $this->ensureBaselineSettings();

        $user = User::where('email', $email)->first();

        if ($user) {
            if ($user->role === UserRole::Admin) {
                $this->info("{$email} is already an admin.");
            } else {
                $user->role = UserRole::Admin;
                $user->status = UserStatus::Active;
                $user->save();
                $this->info("Promoted {$email} to admin.");
            }

            if ($this->confirm('Set a new password for this account?', false)) {
                $user->password = $this->askForPassword();
                $user->save();
                $this->info('Password updated.');
            }

            return self::SUCCESS;
        }

        $name = (string) $this->ask('Admin name', 'Admin');
        $password = $this->askForPassword();

        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = $password; // 'hashed' cast on the model hashes this
        $user->role = UserRole::Admin;
        $user->status = UserStatus::Active;
        $user->email_verified_at = now();
        $user->balance = 0;
        $user->save();

        $this->info("Admin created: {$email}");
        $this->line('Log in at /login, then set your USD→NGN rate and paste the live API keys under /admin/settings.');

        return self::SUCCESS;
    }

    private function askForPassword(): string
    {
        while (true) {
            $password = (string) $this->secret('Password (min 8 characters)');
            if (strlen($password) < 8) {
                $this->error('Too short, at least 8 characters.');

                continue;
            }
            if ($this->secret('Confirm password') !== $password) {
                $this->error('Passwords do not match, try again.');

                continue;
            }

            return Hash::make($password);
        }
    }

    /**
     * Seed the pricing settings a live instance needs to render coherent
     * prices, only where a value is not already set. The admin can adjust all
     * of these under /admin/settings; this just avoids a rate of 0 on a fresh
     * database.
     */
    private function ensureBaselineSettings(): void
    {
        $defaults = [
            'site_name' => config('app.name'),
            'usd_ngn_rate' => '1400',
            'usd_ngn_buffer_percent' => '2',
            'default_markup_percentage' => '25',
            'provider_max_price_buffer_percent' => '25',
        ];

        foreach ($defaults as $key => $value) {
            if (Setting::get($key) === null) {
                Setting::set($key, $value);
                $this->line("• Set default {$key} = {$value}");
            }
        }
    }
}
