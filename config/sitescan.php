<?php

/*
| Uji Keamanan Website. Path tool dibaca dari environment (tanpa kredensial di kode).
| Tool yang tidak terpasang dilewati dan dilaporkan sebagai "info", bukan menggagalkan scan.
*/
return [
    // Batas keras seluruh scan (detik) dan jeda minimum untuk domain yang sama.
    'timeout' => (int) env('SITESCAN_TIMEOUT', 1800),
    'cooldown_minutes' => (int) env('SITESCAN_COOLDOWN_MINUTES', 10),

    'http_timeout' => (int) env('SITESCAN_HTTP_TIMEOUT', 15),
    'max_redirects' => 3,

    'tools' => [
        'sslyze' => ['bin' => env('SITESCAN_SSLYZE_BIN', 'sslyze'), 'timeout' => 300],
        'testssl' => ['bin' => env('SITESCAN_TESTSSL_BIN', 'testssl.sh'), 'timeout' => 600],
        'nuclei' => ['bin' => env('SITESCAN_NUCLEI_BIN', 'nuclei'), 'timeout' => 900, 'rate_limit' => (int) env('SITESCAN_NUCLEI_RATE', 10), 'templates' => env('SITESCAN_NUCLEI_TEMPLATES')],
        'subfinder' => ['bin' => env('SITESCAN_SUBFINDER_BIN', 'subfinder'), 'timeout' => 180],
        'nmap' => ['bin' => env('SITESCAN_NMAP_BIN', 'nmap'), 'timeout' => 600],
    ],
];
