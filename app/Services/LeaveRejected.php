<?php

namespace App\Services;

use RuntimeException;

/** Pengajuan atau keputusan izin ditolak karena aturan. Pesannya ditampilkan apa adanya ke pengguna. */
class LeaveRejected extends RuntimeException {}
