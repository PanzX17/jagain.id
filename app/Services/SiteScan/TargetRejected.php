<?php

namespace App\Services\SiteScan;

use RuntimeException;

/** Target ditolak oleh guard SSRF/validasi. Pesan aman ditampilkan ke admin. */
class TargetRejected extends RuntimeException
{
}
