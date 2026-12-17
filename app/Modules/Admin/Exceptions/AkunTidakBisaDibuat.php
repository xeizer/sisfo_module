<?php

namespace App\Modules\Admin\Exceptions;

use Exception;

/**
 * Akun tidak bisa dibuat karena aturan bisnis (data nonaktif, sudah punya akun, dsb).
 * Pesannya aman ditampilkan ke admin.
 */
class AkunTidakBisaDibuat extends Exception {}
