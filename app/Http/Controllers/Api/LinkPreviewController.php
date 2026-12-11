<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LinkPreviewBatchRequest;
use App\Services\LinkPreviewService;
use Illuminate\Http\JsonResponse;

class LinkPreviewController extends Controller
{
    public function __construct(private readonly LinkPreviewService $linkPreviewService) {}

    public function batch(LinkPreviewBatchRequest $request): JsonResponse
    {
        return response()->json($this->linkPreviewService->previews(
            $request->validated('urls'),
            $request->getSchemeAndHttpHost(),
        ));
    }
}
