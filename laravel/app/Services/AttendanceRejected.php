<?php

namespace App\Services;

use RuntimeException;

/** Absen ditolak karena aturan (sudah clock-in, belum waktunya clock-out, dst). Pesannya ditampilkan ke sales. */
class AttendanceRejected extends RuntimeException {}
