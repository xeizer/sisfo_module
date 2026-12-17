<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Login dengan NISN, NIP, username, atau email.
 */
new #[Layout('saya::layouts.tamu')] #[Title('Masuk')] class extends Component
{
    /**
     * Batas percobaan login gagal per menit untuk kombinasi identitas + IP.
     */
    private const int BATAS_PERCOBAAN = 5;

    public string $identitas = '';

    public string $password = '';

    public bool $ingat = false;

    /**
     * @return array<string, list<string>>
     */
    protected function rules(): array
    {
        return [
            'identitas' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'ingat' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'identitas' => 'NISN / NIP / username / email',
        ];
    }

    public function masuk(): void
    {
        $this->validate();

        $identitas = Str::lower(trim($this->identitas));
        $kunci = 'login:'.$identitas.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($kunci, self::BATAS_PERCOBAAN)) {
            $detik = RateLimiter::availableIn($kunci);

            throw ValidationException::withMessages([
                'identitas' => __('auth.throttle', ['seconds' => $detik, 'minutes' => (int) ceil($detik / 60)]),
            ]);
        }

        $kredensial = [
            str_contains($identitas, '@') ? 'email' : 'username' => $identitas,
            'password' => $this->password,
        ];

        if (! Auth::validate($kredensial)) {
            RateLimiter::hit($kunci, 60);
            $this->reset('password');

            throw ValidationException::withMessages(['identitas' => __('auth.failed')]);
        }

        /** @var User $user */
        $user = Auth::getLastAttempted();

        if (! $user->bolehLogin()) {
            $this->reset('password');

            throw ValidationException::withMessages(['identitas' => 'Akun ini tidak aktif. Silakan hubungi admin sekolah.']);
        }

        RateLimiter::clear($kunci);

        Auth::login($user, $this->ingat);
        session()->regenerate();

        $user->forceFill(['terakhir_login_at' => now()])->saveQuietly();

        $this->redirectIntended(route('saya.profil'));
    }
};
?>

<div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-lg font-semibold text-slate-900">Masuk</h1>
    <p class="mt-1 text-sm text-slate-500">{{ \App\Models\Pengaturan::namaLengkap() }}</p>

    <form wire:submit="masuk" class="mt-6 space-y-4">
        <div>
            <label for="identitas" class="block text-sm font-medium text-slate-700">NISN / NIP / username / email</label>
            <input wire:model="identitas" id="identitas" type="text" autocomplete="username" autofocus
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 @error('identitas') border-red-400 @enderror">
            @error('identitas')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input wire:model="password" id="password" type="password" autocomplete="current-password"
                class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 @error('password') border-red-400 @enderror">
            @error('password')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input wire:model="ingat" type="checkbox" class="rounded border-slate-300">
            Ingat saya di perangkat ini
        </label>

        <button type="submit" wire:loading.attr="disabled" wire:target="masuk"
            class="flex w-full items-center justify-center gap-2 rounded-md bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60">
            <span wire:loading.remove wire:target="masuk">Masuk</span>
            <span wire:loading wire:target="masuk">Memeriksa...</span>
        </button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-500">Lupa password? Hubungi admin sekolah.</p>
</div>
