<?php

use support\Request;

return [
    'enable' => true,
    'controller_suffix' => 'Controller',
    'controller_reuse' => false,
    
    'site_title' => 'Sayagi Admin',
    'enable_registration' => getenv('app.enable_registration') === 'true' ? true : false,

    // Nama tabel panel — ubah bila skema database memakai nama lain.
    'tables' => [
        'users'           => 'mein_users',
        'user_profile'    => 'mein_user_profile',
        'roles'           => 'mein_roles',
        'role_privileges' => 'mein_role_privileges',
        'cms_collections' => 'mein_cms_collections',
        'cms_fields'      => 'mein_cms_fields',
        'cms_api_keys'    => 'mein_cms_api_keys',
        'audit_logs'      => 'audit_logs',
    ],

    // Audit log — penyimpanan aksi sensitif (login, CRUD panel, CMS, dll).
    'audit_logs' => [
        'enabled' => true,
        // Driver penyimpanan: mysql | sqlite
        'driver'  => getenv('AUDIT_LOGS_DRIVER') ?: 'mysql',

        // Driver mysql: memakai koneksi di config/database.php.
        'mysql' => [
            // Nama koneksi; null = koneksi default (config('database.default')).
            'connection' => null,
        ],

        // Driver sqlite: satu file per bulan, mis. 2026-11.sqlite / 2026-12.db.
        'sqlite' => [
            // Direktori file (relatif terhadap base_path(), atau path absolut).
            'path'      => 'runtime/audit_logs',
            // Ekstensi file: sqlite | db
            'extension' => 'sqlite',
        ],
    ],

    // Headless CMS
    'cms' => [
        // Prefix tabel fisik untuk setiap collection, mis. cms_articles.
        'table_prefix' => 'cms_',
        // Prefix route REST API.
        'api_prefix'   => '/api/v1',
        // Origin yang diizinkan untuk CORS. '*' membuka semua origin.
        'cors_origin'  => '*',
        // Batas ukuran upload media CMS (byte).
        'upload_max_bytes' => 10 * 1024 * 1024,
    ],
];
