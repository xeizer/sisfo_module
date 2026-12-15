<?php

namespace App\Modules\Saya\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

#[Signature('saya:super-admin')]
#[Description('Buat atau tunjuk satu-satunya akun super-admin')]
class SuperAdminCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $username = Str::lower(trim((string) $this->ask('Username super-admin')));
        $user = User::query()->firstWhere('username', $username);
        $pemegangLama = User::query()->where('super_admin_slot', 1)->first();

        if ($pemegangLama !== null && $pemegangLama->isNot($user)
            && ! $this->confirm("Super-admin saat ini adalah \"{$pemegangLama->username}\". Pindahkan ke \"{$username}\"?")) {
            $this->warn('Dibatalkan. Super-admin tidak berubah.');

            return self::FAILURE;
        }

        if ($user !== null) {
            $this->info("Akun \"{$username}\" sudah ada dan akan dijadikan super-admin.");
            $input = ['username' => $username];
            $password = $this->secret('Password baru (kosongkan bila tidak diganti)');

            if (filled($password)) {
                $input['password'] = $password;
                $input['password_confirmation'] = $this->secret('Ulangi password baru');
            }
        } else {
            $input = [
                'username' => $username,
                'name' => $this->ask('Nama lengkap'),
                'email' => Str::lower(trim((string) $this->ask('Email (boleh kosong)'))) ?: null,
                'password' => $this->secret('Password'),
                'password_confirmation' => $this->secret('Ulangi password'),
            ];
        }

        $validator = Validator::make($input, [
            'username' => ['required', 'max:100', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user)],
            'name' => [Rule::requiredIf($user === null), 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [Rule::requiredIf($user === null), 'confirmed', Password::defaults()],
        ], attributes: ['name' => 'nama lengkap']);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $pesan) {
                $this->error($pesan);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        DB::transaction(function () use ($pemegangLama, &$user, $data): void {
            $pemegangLama?->forceFill(['super_admin_slot' => null])->save();

            $user ??= new User;
            $user->fill($data);
            $user->forceFill(['super_admin_slot' => 1, 'aktif' => true, 'wajib_ganti_password' => false])->save();
        });

        $this->info("Super-admin sekarang: \"{$user->username}\". Login di ".route('saya.login'));

        return self::SUCCESS;
    }
}
