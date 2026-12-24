<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controller as BaseController;

abstract class Controller extends BaseController
{
    use AuthorizesRequests;

    /** How many rows a list may return, however many were asked for. */
    protected function perPage(int $default = 15): int
    {
        return max(1, min(2000, request()->integer('per_page', $default)));
    }
}
