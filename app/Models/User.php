<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Master\Models\Gtk;
use App\Modules\Master\Models\Siswa;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * Akun login. Kolom super_admin_slot sengaja tidak fillable:
 * hanya diisi lewat command saya:super-admin.
 */
#[Fillable(['name', 'username', 'email', 'password', 'ptk_id', 'peserta_didik_id', 'wajib_ganti_password', 'aktif', 'terakhir_login_at'])]
#[Hidden(['password', 'remember_token', 'super_admin_slot'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * Nilai bawaan, disamakan dengan default kolom di database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'aktif' => true,
        'wajib_ganti_password' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'super_admin_slot' => 'integer',
            'wajib_ganti_password' => 'boolean',
            'aktif' => 'boolean',
            'terakhir_login_at' => 'datetime',
        ];
    }

    /**
     * Data GTK pemilik akun (bila akun GTK).
     *
     * @return BelongsTo<Gtk, $this>
     */
    public function gtk(): BelongsTo
    {
        return $this->belongsTo(Gtk::class, 'ptk_id', 'ptk_id');
    }

    /**
     * Data siswa pemilik akun (bila akun siswa).
     *
     * @return BelongsTo<Siswa, $this>
     */
    public function siswa(): BelongsTo
    {
        return $this->belongsTo(Siswa::class, 'peserta_didik_id', 'peserta_didik_id');
    }

    /**
     * Sembunyikan super-admin dari daftar pengguna. Sengaja scope lokal,
     * bukan global scope, supaya login super-admin tidak terganggu.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function tanpaSuperAdmin(Builder $query): void
    {
        $query->whereNull('super_admin_slot');
    }

    public function isSuperAdmin(): bool
    {
        return $this->super_admin_slot === 1;
    }

    /**
     * Akun boleh dipakai bila aktif dan data Master-nya (GTK/siswa) masih aktif.
     * Super-admin selalu boleh, supaya sistem tidak terkunci.
     */
    public function bolehLogin(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->aktif) {
            return false;
        }

        if ($this->ptk_id !== null && $this->gtk?->aktif !== true) {
            return false;
        }

        return $this->peserta_didik_id === null || $this->siswa?->aktif === true;
    }
}
