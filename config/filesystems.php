<?php

/*
 * Almacenamiento en la nube (Supabase Storage, compatible con S3), para el sistema publicado en internet.
 * Con ALMACEN_NUBE=true los discos «public» (fotos de mascotas) y «local» (evidencias de compromiso, fotos
 * de visitas) dejan de usar la carpeta storage/app y se guardan en dos buckets de Supabase:
 * - SUPABASE_BUCKET_PUBLICO: bucket público; ALMACEN_URL_PUBLICA es su dirección pública
 *   (https://<proyecto>.supabase.co/storage/v1/object/public/<bucket>).
 * - SUPABASE_BUCKET_PRIVADO: bucket privado; sus archivos solo los entrega el sistema a quien tiene permiso.
 * Credenciales S3 de Supabase: AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, AWS_DEFAULT_REGION y AWS_ENDPOINT.
 */
$almacenNube = filter_var(env('ALMACEN_NUBE', false), FILTER_VALIDATE_BOOL);

$discoNube = fn (string $bucket, ?string $url = null): array => [
    'driver' => 's3',
    'key' => env('AWS_ACCESS_KEY_ID'),
    'secret' => env('AWS_SECRET_ACCESS_KEY'),
    'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    'bucket' => $bucket,
    'url' => $url ? rtrim($url, '/') : null,
    'endpoint' => env('AWS_ENDPOINT'),
    'use_path_style_endpoint' => true,
    'throw' => false,
    'report' => false,
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => $almacenNube ? $discoNube(env('SUPABASE_BUCKET_PRIVADO', 'pol-privado')) : [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => $almacenNube ? $discoNube(env('SUPABASE_BUCKET_PUBLICO', 'pol-publico'), env('ALMACEN_URL_PUBLICA')) : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
