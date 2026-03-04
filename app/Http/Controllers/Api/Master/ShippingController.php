<?php

namespace App\Http\Controllers\Api\Master;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ShippingController extends SimpleMasterController
{
    protected string $table = 'shipping';
}
