<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Exception;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LinkPreviewService
{
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    /**
     * Only the <head> (or the first 150 KB) is parsed, to save memory and CPU.
     */
    private const MAX_PARSED_BYTES = 150000;

    /**
     * Links to this application are never fetched. Remote previews are fetched
     * concurrently and cached for a day, failures included.
     *
     * @param  list<string>  $urls
     * @return array<string, array{url: string, title: ?string, description: string, image: ?string, favicon: ?string}>
     */
    public function previews(array $urls, string $serverUrl): array
    {
        $localHosts = $this->localHosts($serverUrl);
        $results = [];
        $urlsToFetch = [];

        foreach (array_unique($urls) as $url) {
            $host = $this->host($url);

            if (in_array($host, $localHosts)) {
                $results[$url] = $this->localPreview($url, $host);

                continue;
            }

            $cached = Cache::get($this->cacheKey($url));

            if ($cached) {
                $results[$url] = $cached;
            } else {
                $urlsToFetch[] = $url;
            }
        }

        return array_merge($results, $this->fetchPreviews($urlsToFetch));
    }

    /**
     * @return list<string>
     */
    private function localHosts(string $serverUrl): array
    {
        $localHosts = ['localhost', '127.0.0.1', '127.0.0.2', '::1', $this->host(config('app.url', ''))];

        $serverHost = $this->host($serverUrl);

        if ($serverHost) {
            $localHosts[] = $serverHost;
        }

        return $localHosts;
    }

    /**
     * @param  list<string>  $urls
     * @return array<string, array{url: string, title: ?string, description: string, image: ?string, favicon: ?string}>
     */
    private function fetchPreviews(array $urls): array
    {
        if (empty($urls)) {
            return [];
        }

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $url) => $pool->timeout(3)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->get($url),
            $urls,
        ));

        $results = [];

        foreach ($urls as $index => $url) {
            $data = $this->previewFromResponse($responses[$index], $url);

            Cache::put($this->cacheKey($url), $data, now()->addDay());
            $results[$url] = $data;
        }

        return $results;
    }

    /**
     * @return array{url: string, title: ?string, description: string, image: ?string, favicon: ?string}
     */
    private function previewFromResponse(mixed $response, string $url): array
    {
        try {
            if ($response instanceof Exception || ! $response->successful()) {
                throw new Exception('Failed to fetch '.$url);
            }

            return $this->parseResponse($response, $url);
        } catch (Exception) {
            return [
                'url' => $url,
                'title' => parse_url($url, PHP_URL_HOST),
                'description' => '',
                'image' => null,
                'favicon' => null,
            ];
        }
    }

    /**
     * @return array{url: string, title: ?string, description: string, image: ?string, favicon: ?string}
     */
    private function parseResponse(Response $response, string $url): array
    {
        $contentType = $response->header('Content-Type', '');

        if (! str_contains($contentType, 'text/html')) {
            return [
                'url' => $url,
                'title' => basename($url) ?: parse_url($url, PHP_URL_HOST),
                'description' => 'Link to file: '.$contentType,
                'image' => null,
                'favicon' => null,
            ];
        }

        $xpath = $this->headXPath($response->body());

        $title = $this->firstMatch($xpath, [
            '//meta[@property="og:title"]/@content',
            '//meta[@name="twitter:title"]/@content',
            '//title',
        ]) ?: parse_url($url, PHP_URL_HOST);

        $description = $this->firstMatch($xpath, [
            '//meta[@property="og:description"]/@content',
            '//meta[@name="twitter:description"]/@content',
            '//meta[@name="description"]/@content',
        ]);

        $image = $this->firstMatch($xpath, [
            '//meta[@property="og:image"]/@content',
            '//meta[@name="twitter:image"]/@content',
        ]);

        $favicon = $this->firstMatch($xpath, [
            '//link[@rel="icon"]/@href',
            '//link[@rel="shortcut icon"]/@href',
            '//link[@rel="apple-touch-icon"]/@href',
        ]);

        return [
            'url' => $url,
            'title' => trim($title),
            'description' => trim($description),
            'image' => $image ? $this->resolveUrl($image, $url) : $image,
            'favicon' => $favicon ? $this->resolveUrl($favicon, $url) : null,
        ];
    }

    private function headXPath(string $html): DOMXPath
    {
        $headEnd = stripos($html, '</head>');

        $html = $headEnd !== false
            ? substr($html, 0, $headEnd + 7)
            : substr($html, 0, self::MAX_PARSED_BYTES);

        $doc = new DOMDocument;
        @$doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'), LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($doc);
    }

    /**
     * @param  list<string>  $queries
     */
    private function firstMatch(DOMXPath $xpath, array $queries): ?string
    {
        foreach ($queries as $query) {
            $nodes = $xpath->query($query);

            if ($nodes && $nodes->length > 0) {
                return $nodes->item(0)->nodeValue;
            }
        }

        return null;
    }

    private function resolveUrl(string $path, string $baseUrl): string
    {
        if (parse_url($path, PHP_URL_SCHEME) !== null) {
            return $path;
        }

        $parts = parse_url($baseUrl);
        $domain = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($path, '//')) {
            return $parts['scheme'].':'.$path;
        }

        if (str_starts_with($path, '/')) {
            return $domain.$path;
        }

        $basePath = $parts['path'] ?? '/';

        if (! str_ends_with($basePath, '/')) {
            $basePath = dirname($basePath).'/';
        }

        return $domain.$basePath.$path;
    }

    /**
     * @return array{url: string, title: string, description: string, image: null, favicon: null}
     */
    private function localPreview(string $url, string $host): array
    {
        return [
            'url' => $url,
            'title' => $host ?: 'Local Link',
            'description' => 'Link to local page',
            'image' => null,
            'favicon' => null,
        ];
    }

    private function host(?string $url): string
    {
        return strtolower(parse_url((string) $url, PHP_URL_HOST) ?? '');
    }

    private function cacheKey(string $url): string
    {
        return 'link_preview_'.md5($url);
    }
}
