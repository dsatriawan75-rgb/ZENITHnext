<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supabase Configuration
    |--------------------------------------------------------------------------
    | Isi nilai ini di file .env kamu
    | JANGAN hardcode API key langsung di sini
    */

    'url'              => env('SUPABASE_URL'),               // https://xxxx.supabase.co
    'anon_key'         => env('SUPABASE_ANON_KEY'),          // public anon key
    'service_role_key' => env('SUPABASE_SERVICE_ROLE_KEY'),  // ⚠️ hanya untuk server-side
    'db_schema'        => env('SUPABASE_DB_SCHEMA', 'public'),

];
