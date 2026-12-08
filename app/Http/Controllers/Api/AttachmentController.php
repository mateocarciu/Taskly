<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Task;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    /**
     * MIME types that are safe to render inline in the browser. Everything else
     * (including SVG, HTML and other active content) is always served as a download.
     *
     * @var list<string>
     */
    private const INLINE_MIME_TYPES = [
        'image/png',
        'image/jpeg',
        'image/gif',
        'image/webp',
        'application/pdf',
    ];

    public function __construct(private readonly AttachmentService $attachmentService) {}

    public function show(Request $request, string $id): StreamedResponse
    {
        $attachment = Attachment::findOrFail($id);

        abort_unless($this->attachmentService->canAccess($attachment, $request->user()), 403);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($attachment->path), 404);

        $mimeType = strtolower($attachment->mime_type);
        $inline = in_array($mimeType, self::INLINE_MIME_TYPES, true);

        return $disk->response(
            $attachment->path,
            $attachment->filename,
            $this->securityHeaders($mimeType, $inline),
            $inline ? 'inline' : 'attachment',
        );
    }

    /**
     * Only task attachments can be deleted on their own: chat attachments are
     * removed together with their message (see ChatService::deleteMessage).
     */
    public function destroy(Request $request, string $id): Response
    {
        $attachment = Attachment::findOrFail($id);

        abort_unless($this->attachmentService->canAccess($attachment, $request->user()), 403);
        abort_unless($attachment->attachable instanceof Task, 403);

        $this->attachmentService->delete($attachment);

        return response()->noContent();
    }

    /**
     * @return array<string, string>
     */
    private function securityHeaders(string $mimeType, bool $inline): array
    {
        $headers = [
            // Never let the browser guess a different (potentially executable) type.
            'X-Content-Type-Options' => 'nosniff',
            'Content-Type' => $inline ? $mimeType : 'application/octet-stream',
        ];

        // Sandbox inline images so they can never run script in our origin. PDFs are
        // excluded because browsers refuse to load their built-in PDF viewer in a
        // sandboxed document; PDF scripts run inside the viewer, not in our origin.
        if ($inline && str_starts_with($mimeType, 'image/')) {
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return $headers;
    }
}
