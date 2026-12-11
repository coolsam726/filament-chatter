<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Jobs\FetchLinkPreview;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Illuminate\Support\Facades\Http;

class LinkPreviewFetcher
{
    public function queueFor(Message $message): void
    {
        foreach (array_slice($this->urls((string) $message->body), 0, 3) as $url) {
            if (! $this->isPublicHttpUrl($url)) {
                continue;
            }

            $preview = LinkPreview::query()->firstOrCreate(
                ['message_id' => $message->id, 'url' => $url],
                ['status' => 'pending'],
            );

            if ($preview->status === 'pending') {
                FetchLinkPreview::dispatch($preview->id);
            }
        }
    }

    public function fill(LinkPreview $preview): void
    {
        if (! $this->isPublicHttpUrl($preview->url)) {
            $preview->update(['status' => 'failed']);

            return;
        }

        try {
            $response = Http::withOptions(['allow_redirects' => false])
                ->timeout(3)
                ->withHeaders(['User-Agent' => 'Coolsam\Chatter/1.0'])
                ->get($preview->url);

            $body = $response->body();

            if (! $response->successful() || strlen($body) > 1_000_000) {
                $preview->update(['status' => 'failed']);

                return;
            }

            $preview->update([
                'title' => $this->meta($body, 'og:title') ?? $this->title($body),
                'description' => $this->meta($body, 'og:description') ?? $this->meta($body, 'description'),
                'image_url' => $this->meta($body, 'og:image'),
                'status' => 'ready',
            ]);
        } catch (\Throwable) {
            $preview->update(['status' => 'failed']);
        }
    }

    /**
     * @return array<int, string>
     */
    public function urls(string $html): array
    {
        preg_match_all('#https?://[^\s<>"\']+#i', html_entity_decode(strip_tags($html)), $matches);

        $urls = [];

        foreach ($matches[0] ?? [] as $url) {
            $url = rtrim($url, '.,);]');

            if ($this->isPublicHttpUrl($url)) {
                $urls[$url] = $url;
            }
        }

        return array_values($urls);
    }

    public function isPublicHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
            return false;
        }

        $host = (string) ($parts['host'] ?? '');

        // @codeCoverageIgnoreStart
        // PHP 8.4+ parse_url never returns http(s) with an empty host; older PHP could.
        if ($host === '') {
            return false;
        }
        // @codeCoverageIgnoreEnd

        foreach ($this->ips($host) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return $this->ips($host) !== [];
    }

    /**
     * @return array<int, string>
     */
    protected function ips(string $host): array
    {
        if (ChatterSettings::$resolveHostIps instanceof \Closure) {
            $ips = (ChatterSettings::$resolveHostIps)($host);

            return is_array($ips) ? array_values(array_filter($ips, 'is_string')) : [];
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $resolved = gethostbynamel($host);

        return is_array($resolved) ? $resolved : [];
    }

    protected function title(string $html): ?string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches) !== 1) {
            return null;
        }

        $title = trim(html_entity_decode(strip_tags($matches[1])));

        return $title === '' ? null : $title;
    }

    protected function meta(string $html, string $name): ?string
    {
        $pattern = '/<meta[^>]+(?:property|name)=["\']'.preg_quote($name, '/').'["\'][^>]+content=["\']([^"\']+)["\'][^>]*>/i';
        $alternate = '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']'.preg_quote($name, '/').'["\'][^>]*>/i';

        if (preg_match($pattern, $html, $matches) === 1 || preg_match($alternate, $html, $matches) === 1) {
            $value = trim(html_entity_decode($matches[1]));

            return $value === '' ? null : $value;
        }

        return null;
    }
}
