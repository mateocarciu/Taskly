<?php

namespace App\Http\Resources\Concerns;

use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;

trait CursorPaginatesCollection
{
    /**
     * The page's items through this resource, with what the client needs to load the
     * next page.
     *
     * @param  CursorPaginator<int, mixed>  $page
     * @return array{data: array<int, array<string, mixed>>, pagination: array{has_more: bool, next_cursor: string|null}}
     */
    public static function cursorPaginated(CursorPaginator $page, Request $request): array
    {
        return [
            'data' => static::collection($page->items())->resolve($request),
            'pagination' => [
                'has_more' => $page->hasMorePages(),
                'next_cursor' => $page->nextCursor()?->encode(),
            ],
        ];
    }
}
