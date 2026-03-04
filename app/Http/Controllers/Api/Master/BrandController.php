<?php

namespace App\Http\Controllers\Api\Master;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class BrandController extends SimpleMasterController
{
    protected string $table = 'brand';
}
