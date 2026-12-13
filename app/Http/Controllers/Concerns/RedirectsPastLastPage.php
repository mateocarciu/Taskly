<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

trait RedirectsPastLastPage
{
    /**
     * A page past the end, typically after deleting the last item on it, goes to the
     * new last page instead of showing an empty list. The rest of the query is kept.
     *
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     */
    protected function redirectPastLastPage(LengthAwarePaginator $paginator, Request $request): ?RedirectResponse
    {
        if ($paginator->currentPage() <= $paginator->lastPage()) {
            return null;
        }

        return redirect()->to($paginator->lastPage() === 1
            ? $request->fullUrlWithoutQuery('page')
            : $request->fullUrlWithQuery(['page' => $paginator->lastPage()]));
    }
}
