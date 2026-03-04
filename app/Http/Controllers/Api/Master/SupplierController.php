<?php

namespace App\Http\Controllers\Api\Master;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class SupplierController extends SimpleMasterController
{
    protected string $table          = 'supplier';
    protected array  $fillableFields = ['kode','nama','kontak','alamat','deskripsi','status'];
}
