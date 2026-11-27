<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /** Page sizes a list may offer (the "records per page" selector). Anything else falls back to the default. */
    public const PER_PAGE_OPTIONS = [10, 15, 20, 25, 50];

    /** Page size for a paginated list: `?per_page=` if it is one of the allowed sizes, otherwise $default. */
    protected function perPage(Request $request, int $default = 15): int
    {
        $asked = (int) $request->query('per_page', $default);

        return in_array($asked, self::PER_PAGE_OPTIONS, true) ? $asked : $default;
    }
}
