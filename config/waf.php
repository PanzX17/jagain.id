<?php

return [

    // FastAPI inference service (backend/main.py). Keep it bound to 127.0.0.1 in production.
    'ai_url' => env('WAF_AI_URL', 'http://127.0.0.1:5000'),
    'ai_timeout' => (float) env('WAF_AI_TIMEOUT', 3),

    // Shared secret for external websites calling /api/v1/*. Sent as the X-API-Key header.
    // Empty = API is open, which is only allowed when APP_ENV=local.
    'api_key' => env('WAF_API_KEY'),

    // Quick-fill demo accounts on the login page. Defaults to on only for local development.
    'show_demo_accounts' => env('WAF_SHOW_DEMO_ACCOUNTS', env('APP_ENV') === 'local'),

    'metrics_path' => base_path('models/metrics.json'),

    // Requests per minute allowed per API client (falls back to per-IP when no client key is used).
    // A website behind the middleware sends ALL its visitor traffic, so keep this generous.
    'api_rate_per_minute' => (int) env('WAF_API_RATE', 600),

    // Training datasets (CSV). The registry lives in the `datasets` table; Python reads the
    // enabled ones from manifest.json, which Laravel rewrites on every change.
    'dataset_dir' => env('WAF_DATASET_DIR', base_path('Dataset')),
    'dataset_manifest' => env('WAF_DATASET_DIR', base_path('Dataset')) . DIRECTORY_SEPARATOR . 'manifest.json',
    'dataset_max_mb' => (int) env('WAF_DATASET_MAX_MB', 50),

    // Python used to run backend/train.py from the dashboard.
    'python_bin' => env('WAF_PYTHON', 'python'),
    'training_dir' => env('WAF_TRAINING_DIR', storage_path('app/training')),

    /*
    | Role-based access control. This is the single source of truth: routes use
    | these permissions through Gates (AppServiceProvider) and the "Pengguna & Akses"
    | page renders its permission matrix from this same array.
    */
    'roles' => [
        'admin' => 'Security Admin',
        'user' => 'Pengguna',
    ],

    // Paket langganan SIMULASI (tidak ada pembayaran). Harga hanya tampilan, dalam dolar AS per bulan.
    // 'sites' = batas website (API key) per akun Pengguna dan benar-benar diberlakukan.
    'plans' => [
        'free' => ['label' => 'Free', 'price' => 0, 'sites' => 1],
        'pro' => ['label' => 'Pro', 'price' => 9, 'sites' => 5],
        'business' => ['label' => 'Business', 'price' => 29, 'sites' => 20],
    ],

    'permissions' => [
        'model.view' => [
            'label' => 'Melihat evaluasi & metrik model',
            'roles' => ['admin'],
        ],
        'scan.run' => [
            'label' => 'Menjalankan inspeksi payload & HTTP request',
            'roles' => ['admin'],
        ],
        'logs.view' => [
            'label' => 'Melihat ringkasan & log forensik',
            'roles' => ['admin', 'user'],
        ],
        'logs.export' => [
            'label' => 'Mengekspor log ke CSV',
            'roles' => ['admin'],
        ],
        'logs.clear' => [
            'label' => 'Menghapus seluruh log',
            'roles' => ['admin'],
        ],
        'datasets.view' => [
            'label' => 'Melihat & mengunduh dataset pelatihan',
            'roles' => ['admin'],
        ],
        'datasets.manage' => [
            'label' => 'Menambah, mengubah, dan menghapus dataset',
            'roles' => ['admin'],
        ],
        'model.train' => [
            'label' => 'Melatih ulang model AI',
            'roles' => ['admin'],
        ],
        'api.manage' => [
            'label' => 'Mengelola website terhubung & API key',
            'roles' => ['admin', 'user'],
        ],
        'users.view' => [
            'label' => 'Melihat daftar pengguna',
            'roles' => ['admin'],
        ],
        'users.manage' => [
            'label' => 'Menambah pengguna, mengubah peran & status',
            'roles' => ['admin'],
        ],
        'landing.manage' => [
            'label' => 'Mengelola konten beranda (alamat, email, testimoni, proyek & pesan kontak)',
            'roles' => ['admin'],
        ],
        'sitescan.run' => [
            'label' => 'Uji Keamanan Website: memindai domain milik sendiri & melihat hasilnya',
            'roles' => ['admin'],
        ],
    ],
];
