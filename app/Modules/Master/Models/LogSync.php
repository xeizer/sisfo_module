<?php

namespace App\Modules\Master\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat proses sinkron Dapodik. Hanya berisi ringkasan, tidak pernah payload.
 */
#[Table(name: 'master_log_sync')]
#[Fillable(['user_id', 'mulai_at', 'selesai_at', 'status', 'ringkasan', 'pesan_error'])]
class LogSync extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mulai_at' => 'datetime',
            'selesai_at' => 'datetime',
            'ringkasan' => 'array',
        ];
    }

    /**
     * Pengguna yang menjalankan sync (null bila lewat artisan).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
