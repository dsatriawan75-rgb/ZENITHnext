<?php

namespace App\Http\Controllers\Api\Master;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CustomerController extends SimpleMasterController
{
    protected string $table          = 'customer';
    protected array  $fillableFields = ['kode','nama','alamat','kontak','status'];
}
