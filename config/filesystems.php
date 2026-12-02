<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | "local" is internal scratch space (imports, export staging, temp files).
    | It is never served over HTTP.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | public  → logo, gallery and public website assets ONLY (served at /storage).
    | private → identity proofs, member documents, nomination documents,
    |           support attachments, receipts and generated ID cards.
    |           Never web-accessible: files are streamed only through
    |           authorized controllers (policies decide who may read them).
    | local   → internal scratch space, not web-accessible.
    |
    | "serve" is false on every non-public disk so Laravel does not register
    | a file-serving route for it.
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/local'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        'private' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Only the public disk is linked into /public. The private disk must never
    | be linked or placed under the web root.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
