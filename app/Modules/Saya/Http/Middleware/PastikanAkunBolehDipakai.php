<?php

namespace App\Modules\Saya\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dipasang di grup web untuk semua modul:
 * 1. Akun yang dinonaktifkan (atau data Master-nya nonaktif) langsung dikeluarkan.
 * 2. Akun yang wajib ganti password diarahkan ke halaman ganti password.
 */
class PastikanAkunBolehDipakai
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! $user->bolehLogin()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('saya.login')
                ->with('peringatan', 'Akun Anda tidak aktif. Silakan hubungi admin sekolah.');
        }

        if ($user->wajib_ganti_password
            && ! $request->routeIs('saya.ganti-password', 'saya.keluar')
            && ! Livewire::isLivewireRequest()) {
            return redirect()->route('saya.ganti-password')
                ->with('peringatan', 'Silakan ganti password Anda terlebih dahulu.');
        }

        return $next($request);
    }
}
