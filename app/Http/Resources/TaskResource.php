<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use App\Models\Task;
use App\Models\TaskEvent;
use DOMDocument;
use DOMNode;
use DOMText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    private const INDEX_DESCRIPTION_PREVIEW_LIMIT = 100;

    private const SECONDS_PER_DAY = 86400;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'team_id' => $this->team_id,
            'column_id' => $this->column_id,
            'order' => $this->order,
            'title' => $this->title,
            'description' => $this->descriptionFor($request),
            'days_in_column' => $this->daysInColumn(),
            'due_date' => $this->due_date?->toIso8601String(),
            'created_by' => $this->created_by,
            'assigned_to' => $this->assigned_to,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'assignee' => $this->whenLoaded('assignee', fn () => [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ]),
            'column' => $this->whenLoaded('column', fn () => [
                'id' => $this->column->id,
                'name' => $this->column->name,
                'type' => $this->column->type,
            ]),
            'events' => $this->whenLoaded('events', fn () => $this->eventsData()),
            'tags' => $this->whenLoaded(
                'tags',
                fn () => TagResource::collection($this->tags)->resolve()
            ),
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachmentsData()),
        ];
    }

    /**
     * Includes the time accumulated during previous visits of the current column.
     */
    private function daysInColumn(): int
    {
        $historicalSeconds = ($this->time_spent_in_columns ?? [])[$this->column_id] ?? 0;

        return (int) floor(($historicalSeconds + $this->resource->secondsInCurrentColumn()) / self::SECONDS_PER_DAY);
    }

    /**
     * Board listings only get a truncated HTML preview of the description.
     */
    private function descriptionFor(Request $request): ?string
    {
        $isBoardListing = $request->routeIs('tasks.index') || $request->routeIs('columns.tasks.index');

        if (! $isBoardListing || ! is_string($this->description)) {
            return $this->description;
        }

        return $this->buildDescriptionPreview($this->description, self::INDEX_DESCRIPTION_PREVIEW_LIMIT);
    }

    /**
     * @return Collection<int, array{id: int, type: string, created_at: ?string, actor: array{id: int, name: string}|null, metadata: array<string, mixed>}>
     */
    private function eventsData(): Collection
    {
        return $this->events->map(fn (TaskEvent $event) => [
            'id' => $event->id,
            'type' => $event->type,
            'created_at' => $event->created_at?->toIso8601String(),
            'actor' => $event->relationLoaded('actor') && $event->actor
                ? [
                    'id' => $event->actor->id,
                    'name' => $event->actor->name,
                ]
                : null,
            'metadata' => $event->metadata ?? [],
        ])->values();
    }

    /**
     * @return Collection<int, array{id: string, filename: string, mime_type: string, size: int, url: string}>
     */
    private function attachmentsData(): Collection
    {
        return $this->attachments->map(fn (Attachment $attachment) => [
            'id' => $attachment->id,
            'filename' => $attachment->filename,
            'mime_type' => $attachment->mime_type,
            'size' => $attachment->size,
            'url' => route('attachments.show', $attachment->id),
        ])->values();
    }

    /**
     * Truncates the text content to the limit while keeping the rich text markup intact.
     */
    private function buildDescriptionPreview(string $html, int $limit): ?string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousUseInternalErrors = libxml_use_internal_errors(true);

        try {
            $dom->loadHTML(
                '<?xml encoding="utf-8" ?><div id="preview">'.$html.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );

            $container = $dom->getElementById('preview');

            if (! $container) {
                return null;
            }

            $remaining = $limit;
            $preview = $dom->createElement('div');

            foreach (iterator_to_array($container->childNodes) as $child) {
                if ($remaining <= 0) {
                    break;
                }

                $preview->appendChild($this->clonePreviewNode($dom, $child, $remaining));
            }

            $htmlPreview = '';

            foreach ($preview->childNodes as $child) {
                $htmlPreview .= $dom->saveHTML($child);
            }

            return trim($htmlPreview) !== '' ? $htmlPreview : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousUseInternalErrors);
        }
    }

    /**
     * Decrements $remaining by the text it copies and truncates the text node that crosses the limit.
     */
    private function clonePreviewNode(DOMDocument $dom, DOMNode $node, int &$remaining): DOMNode
    {
        if ($node instanceof DOMText) {
            $text = $node->wholeText;

            if (mb_strlen($text) <= $remaining) {
                $remaining -= mb_strlen($text);

                return $dom->createTextNode($text);
            }

            $snippet = mb_substr($text, 0, $remaining);
            $remaining = 0;

            return $dom->createTextNode(rtrim($snippet).'...');
        }

        $clone = $dom->createElement($node->nodeName);

        foreach ($node->attributes ?? [] as $attribute) {
            $clone->setAttribute($attribute->nodeName, $attribute->nodeValue);
        }

        foreach (iterator_to_array($node->childNodes) as $childNode) {
            if ($remaining <= 0) {
                break;
            }

            $clone->appendChild($this->clonePreviewNode($dom, $childNode, $remaining));
        }

        return $clone;
    }
}
