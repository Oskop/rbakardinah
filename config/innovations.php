<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Identitas & Label Fitur Bank Inovasi (Single Source of Truth)
    |--------------------------------------------------------------------------
    | Ubah nilai di bawah ini (atau melalui .env) untuk mengganti nama fitur
    | di seluruh menu navigasi, halaman manajemen internal, katalog publik,
    | hak akses delegasi, serta dokumentasi REST API sekaligus.
    */
    'feature_name' => env('INNOVATIONS_FEATURE_NAME', 'Bank Inovasi'),

    'public_title' => env('INNOVATIONS_PUBLIC_TITLE', 'Bank Inovasi RSUD Kardinah Kota Tegal'),

    'public_subtitle' => env(
        'INNOVATIONS_PUBLIC_SUBTITLE',
        'Etalase inovasi pelayanan kesehatan, transformasi digital, dan tata kelola RSUD Kardinah Kota Tegal.'
    ),

    'menu_icon' => env('INNOVATIONS_MENU_ICON', '💡'),

    /*
    |--------------------------------------------------------------------------
    | Pengaturan Akses REST API Publik (/api/v1/innovations)
    |--------------------------------------------------------------------------
    | Jika true, akses ke /api/v1/innovations memerlukan API Key (Bearer / X-API-KEY)
    | konsisten dengan endpoint /api/v1/pagu. Set false di .env apabila website
    | publik ingin menarik katalog inovasi terpublikasi secara langsung tanpa API Key.
    */
    'api_require_key' => filter_var(env('INNOVATIONS_API_REQUIRE_KEY', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Referensi Nilai Pilihan (Bentuk Inovasi, Status, Kerjasama, & Media)
    |--------------------------------------------------------------------------
    */
    'types' => [
        'Aplikasi' => 'Aplikasi',
        'Tata Kelola' => 'Tata Kelola',
        'Pelayanan' => 'Pelayanan',
        'Lainnya' => 'Lainnya',
    ],

    'operational_statuses' => [
        'aktif' => 'Aktif',
        'manual' => 'Berjalan Manual',
        'pengembangan' => 'Dalam Pengembangan',
        'nonaktif' => 'Nonaktif / Dihentikan',
    ],

    'collaboration_types' => [
        'integrasi' => 'Integrasi Sistem',
        'kerjasama' => 'Kerjasama / PKS',
        'kso' => 'KSO (Kerja Sama Operasi)',
        'mou' => 'MoU / Nota Kesepahaman',
        'koordinasi' => 'Koordinasi Lintas Sektor',
        'lainnya' => 'Lainnya',
    ],

    'media_roles' => [
        'gallery' => 'Galeri / Dokumentasi',
        'screenshot' => 'Tangkapan Layar (Screenshot)',
        'infographic' => 'Infografis / Poster',
        'other' => 'Gambar Lainnya',
    ],

    /*
    |--------------------------------------------------------------------------
    | Batas Unggahan Berkas (dalam Kilobyte)
    |--------------------------------------------------------------------------
    */
    'max_image_size_kb' => (int) env('INNOVATIONS_MAX_IMAGE_SIZE_KB', 4096),
    'max_pdf_size_kb' => (int) env('INNOVATIONS_MAX_PDF_SIZE_KB', 10240),
];
