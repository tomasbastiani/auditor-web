<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /** per_page acotado (máximo configurable, 100 por defecto). */
    protected function perPage(Request $request): int
    {
        $max = (int) config('auditor.pagination.max', 100);
        $default = (int) config('auditor.pagination.default', 15);

        return max(1, min($max, (int) $request->query('per_page', $default)));
    }
}
