<?php

namespace App\Modules\Master\Exceptions;

use Exception;

/**
 * Kegagalan yang wajar terjadi saat berhubungan dengan Dapodik.
 * Pesannya aman ditampilkan ke pengguna: tanpa token dan tanpa isi respons.
 */
class DapodikException extends Exception
{
    /**
     * Sync dihentikan oleh rem pengaman, bukan karena error.
     */
    public bool $dibatalkan = false;

    /**
     * Buat exception untuk sync yang dibatalkan oleh rem pengaman.
     */
    public static function dibatalkan(string $pesan): self
    {
        $exception = new self($pesan);
        $exception->dibatalkan = true;

        return $exception;
    }
}
