<?php

use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Ganti password akun sendiri. Wajib dilakukan bila akun ditandai wajib_ganti_password.
 */
new #[Layout('saya::layouts.app')] #[Title('Ganti password')] class extends Component
{
    public string $passwordSaatIni = '';

    public string $passwordBaru = '';

    public string $passwordBaru_confirmation = '';

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'passwordSaatIni' => ['required', 'string', 'current_password:web'],
            'passwordBaru' => ['required', 'string', 'confirmed', 'different:passwordSaatIni', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'passwordSaatIni' => 'password saat ini',
            'passwordBaru' => 'password baru',
        ];
    }

    public function simpan(): void
    {
        $this->validate();

        auth()->user()->forceFill([
            'password' => $this->passwordBaru,
            'wajib_ganti_password' => false,
        ])->save();

        session()->regenerate();
        session()->flash('status', 'Password berhasil diganti.');

        $this->redirectRoute('saya.profil');
    }
};
?>

<section class="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-lg font-semibold text-slate-900">Ganti password</h1>

    @if (auth()->user()->wajib_ganti_password)
        <p class="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            Password Anda masih password awal dari admin. Ganti dulu sebelum memakai sistem.
        </p>
    @endif

    <form wire:submit="simpan" class="mt-6 space-y-4">
        @foreach ([
            'passwordSaatIni' => ['Password saat ini', 'current-password'],
            'passwordBaru' => ['Password baru (minimal 8 karakter)', 'new-password'],
            'passwordBaru_confirmation' => ['Ulangi password baru', 'new-password'],
        ] as $field => [$label, $autocomplete])
            <div wire:key="field-{{ $field }}">
                <label for="{{ $field }}" class="block text-sm font-medium text-slate-700">{{ $label }}</label>
                <input wire:model="{{ $field }}" id="{{ $field }}" type="password" autocomplete="{{ $autocomplete }}"
                    class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500 @error($field) border-red-400 @enderror">
                @error($field)
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endforeach

        <button type="submit" wire:loading.attr="disabled" wire:target="simpan"
            class="flex w-full items-center justify-center rounded-md bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60">
            <span wire:loading.remove wire:target="simpan">Simpan password</span>
            <span wire:loading wire:target="simpan">Menyimpan...</span>
        </button>
    </form>
</section>
