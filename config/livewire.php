<?php

// Only what GaiaCP changes; every other Livewire option keeps the package's default.
return [
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => null, // Livewire's default: required, file, up to 12 MB; each field then checks its own types and size
        'directory' => null, // livewire-tmp
        // Livewire allows 60 a minute; nobody fills more than a few upload fields a minute (App\Support\TemporaryUploads)
        'middleware' => 'throttle:20,1',
        'preview_mimes' => ['png', 'gif', 'bmp', 'svg', 'wav', 'mp4', 'mov', 'avi', 'wmv', 'mp3', 'm4a', 'jpg', 'jpeg', 'mpga', 'webp', 'wma'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
