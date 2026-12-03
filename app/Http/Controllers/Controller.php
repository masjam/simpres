<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Paginate a query with a user-selectable per-page size (10, 15, 25, 50, 100, or all).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $columns
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginateWithPerPage(
        Builder $query,
        Request $request,
        int $default = 15,
        string $perPageParam = 'per_page',
        string $pageName = 'page',
        array $columns = ['*'],
    ): LengthAwarePaginator {
        $raw = $request->query($perPageParam);

        if ($raw === 'all') {
            $perPage = max(1, min(5000, (clone $query)->count()));
        } else {
            $parsed = (int) $raw;
            $perPage = in_array($parsed, [10, 15, 25, 50, 100], true) ? $parsed : $default;
        }

        return $query->paginate($perPage, $columns, $pageName)->withQueryString();
    }
}
