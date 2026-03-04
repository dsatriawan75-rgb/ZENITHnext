<?php
// config/cache.php
return [
    'default' => env('CACHE_STORE', 'file'),
    'stores'  => [
        'file' => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
        'array' => ['driver' => 'array', 'serialize' => false],
    ],
    'prefix' => 'wms_cache',
];
