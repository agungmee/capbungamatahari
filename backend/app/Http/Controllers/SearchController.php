<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsJson;
use App\Services\ProductQuery;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SearchController extends Controller
{
    use RespondsJson;

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        [$items, $paginator] = ProductQuery::forRequest($request)
            ->whereActive()
            ->search($q)
            ->applyFilters()
            ->applySort()
            ->paginate($request->integer('per_page', 20) ?: 20);

        return $this->paginated($items, $paginator, ['query' => $q]);
    }
}
