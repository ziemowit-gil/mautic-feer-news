<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Service;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Pobiera aktualności z feer.org.pl (JSON albo RSS) i buforuje je.
 *
 * Przy błędzie nigdy nie rzuca wyjątku: loguje go i zwraca ostatnią udaną odpowiedź (do 7 dni) albo pustą listę.
 */
class FeerNewsApiClient
{
    public const MAX_ITEMS = 20;
    private const STALE_TTL = 604800;
    private const ERROR_TTL = 60;

    private HttpClientInterface $http;
    private string $endpoint;
    private string $apiKey;
    private string $authHeader;
    private int $ttl;
    private float $timeout;
    private CacheInterface $cache;
    private LoggerInterface $logger;

    public function __construct(
        ?HttpClientInterface $http = null,
        ?CacheInterface $cache = null,
        ?LoggerInterface $logger = null,
        ?string $endpoint = null,
        ?string $apiKey = null,
        ?string $authHeader = null,
        int|string|null $ttl = null,
        int|float|string|null $timeout = null,
    ) {
        // Mautic podaje puste parametry z config/local.php jako null.
        $this->endpoint   = '' !== trim((string) $endpoint) ? trim((string) $endpoint) : 'https://feer.org.pl/aktualnosci/rss.xml';
        $this->apiKey     = trim((string) $apiKey);
        $this->authHeader = '' !== trim((string) $authHeader) ? trim((string) $authHeader) : 'Authorization';
        $this->ttl        = is_numeric($ttl) ? (int) $ttl : 1800;
        $this->timeout    = is_numeric($timeout) && (float) $timeout > 0 ? (float) $timeout : 5.0;
        $this->http   = $http ?? HttpClient::create();
        $this->cache  = $cache ?? new FilesystemAdapter('feer_news');
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @return list<NewsItem>
     */
    public function latest(int $limit = 3): array
    {
        $limit = max(1, min(self::MAX_ITEMS, $limit));

        return array_slice($this->all(), 0, $limit);
    }

    /**
     * @return list<NewsItem>
     */
    public function all(): array
    {
        try {
            $rows = $this->cache->get($this->key(), function (ItemInterface $item): array {
                $rows = $this->fetch();
                if (null === $rows) {
                    $item->expiresAfter(self::ERROR_TTL); // nie pytamy przez minutę, gdy serwer nie odpowiada

                    return $this->cache->get($this->key('stale'), static function (ItemInterface $i): array {
                        $i->expiresAfter(1);

                        return [];
                    });
                }
                $item->expiresAfter(max(60, $this->ttl));
                $this->cache->delete($this->key('stale'));
                $this->cache->get($this->key('stale'), static function (ItemInterface $i) use ($rows): array {
                    $i->expiresAfter(self::STALE_TTL);

                    return $rows;
                });

                return $rows;
            });
        } catch (\Throwable $e) {
            $this->logger->error('FEER news: cache: '.$e->getMessage(), ['exception' => $e]);
            $rows = $this->fetch() ?? [];
        }

        return array_values(array_map(static fn (array $r) => NewsItem::fromArray($r), array_filter((array) $rows, 'is_array')));
    }

    public function clearCache(): bool
    {
        return $this->cache->delete($this->key()) && $this->cache->delete($this->key('stale'));
    }

    /**
     * @return list<array<string, string|null>>|null null = błąd
     */
    private function fetch(): ?array
    {
        $headers = ['Accept' => 'application/json, application/rss+xml;q=0.9, application/xml;q=0.8'];
        if ('' !== trim($this->apiKey)) {
            $headers[$this->authHeader] = 0 === strcasecmp($this->authHeader, 'Authorization') ? 'Bearer '.trim($this->apiKey) : trim($this->apiKey);
        }
        try {
            $response = $this->http->request('GET', $this->endpoint, [
                'headers'      => $headers,
                'timeout'      => $this->timeout,
                'max_duration' => $this->timeout,
            ]);
            $code = $response->getStatusCode();
            if ($code >= 400) {
                $this->logger->error(sprintf('FEER news: %s odpowiedział HTTP %d', $this->endpoint, $code));

                return null;
            }
            $body = $response->getContent(false);
            $type = strtolower($response->getHeaders(false)['content-type'][0] ?? '');
        } catch (\Throwable $e) {
            $this->logger->error('FEER news: '.$this->endpoint.': '.$e->getMessage());

            return null;
        }

        $items = self::parse($body, $type, $this->endpoint);
        if ([] === $items) {
            $this->logger->warning('FEER news: '.$this->endpoint.' nie zwrócił żadnych aktualności.');

            return null;
        }

        return array_map(static fn (NewsItem $i) => $i->toArray(), array_slice($items, 0, self::MAX_ITEMS));
    }

    /**
     * @return list<NewsItem>
     */
    public static function parse(string $body, string $contentType, string $endpoint): array
    {
        $body = ltrim($body, "\xEF\xBB\xBF \t\r\n");
        if ('' === $body) {
            return [];
        }
        $items = (str_contains($contentType, 'json') || str_starts_with($body, '{') || str_starts_with($body, '['))
            ? self::parseJson($body, $endpoint)
            : self::parseRss($body);

        usort($items, static fn (NewsItem $a, NewsItem $b) => ($b->publishedAt?->getTimestamp() ?? 0) <=> ($a->publishedAt?->getTimestamp() ?? 0));

        return $items;
    }

    /**
     * Pola typowe dla API Laravela: title, slug/url, excerpt/summary, published_at, image_url.
     *
     * @return list<NewsItem>
     */
    private static function parseJson(string $body, string $endpoint): array
    {
        try {
            $json = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($json)) {
            return [];
        }
        $rows = array_is_list($json) ? $json : ($json['data'] ?? $json['news'] ?? $json['items'] ?? []);
        $base = self::origin($endpoint);
        $out  = [];
        foreach ((array) $rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $title = self::text(self::first($r, ['title', 'name']));
            $url   = (string) self::first($r, ['url', 'link', 'permalink']);
            if ('' === $url && '' !== $slug = (string) self::first($r, ['slug'])) {
                $url = $base.'/aktualnosci/'.rawurlencode($slug);
            }
            if ('' === $title || !self::isHttpUrl($url = self::absolute($url, $base))) {
                continue;
            }
            $image = self::first($r, ['image_url', 'image', 'thumbnail', 'thumbnail_url', 'featured_image', 'cover']);
            if (is_array($image)) {
                $image = $image['url'] ?? $image['src'] ?? null;
            }
            $image    = is_string($image) && '' !== $image ? self::absolute($image, $base) : null;
            $category = self::first($r, ['category']);
            if (is_array($category)) {
                $category = $category['name'] ?? null;
            }
            $out[] = new NewsItem(
                title: $title,
                url: $url,
                excerpt: self::excerpt(self::text(self::first($r, ['excerpt', 'summary', 'lead', 'description', 'intro']))),
                publishedAt: self::date(self::first($r, ['published_at', 'publishedAt', 'date', 'created_at'])),
                imageUrl: self::isHttpUrl((string) $image) ? $image : null,
                category: is_string($category) && '' !== $category ? $category : null,
            );
        }

        return $out;
    }

    /**
     * @return list<NewsItem>
     */
    private static function parseRss(string $body): array
    {
        $prev = libxml_use_internal_errors(true);
        $xml  = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);
        if (false === $xml || !isset($xml->channel)) {
            return [];
        }
        $out = [];
        foreach ($xml->channel->item as $item) {
            $title = self::text((string) $item->title);
            $url   = trim((string) $item->link);
            if ('' === $title || !self::isHttpUrl($url)) {
                continue;
            }
            $image = null;
            $media = $item->children('http://search.yahoo.com/mrss/');
            if (isset($media->content)) {
                $image = (string) $media->content->attributes()->url;
            } elseif (isset($item->enclosure) && str_starts_with((string) $item->enclosure['type'], 'image/')) {
                $image = (string) $item->enclosure['url'];
            }
            $out[] = new NewsItem(
                title: $title,
                url: $url,
                // content:encoded ma akapity, więc po zdjęciu znaczników słowa się nie sklejają (opis w RSS bywa sklejony).
                excerpt: self::excerpt(self::text((string) ($item->children('http://purl.org/rss/1.0/modules/content/')->encoded ?? '') ?: (string) $item->description)),
                publishedAt: self::date((string) $item->pubDate),
                imageUrl: null !== $image && self::isHttpUrl($image) ? $image : null,
                category: '' !== ($c = trim((string) $item->category)) ? $c : null,
            );
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string>         $keys
     */
    private static function first(array $row, array $keys): mixed
    {
        foreach ($keys as $k) {
            if (isset($row[$k]) && '' !== $row[$k]) {
                return $row[$k];
            }
        }

        return null;
    }

    private static function text(mixed $v): string
    {
        if (!is_scalar($v)) {
            return '';
        }
        $v = (string) preg_replace('~<(br\s*/?|/(p|div|li|h[1-6]|blockquote|tr|td))>~i', ' ', (string) $v);
        $v = html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $v));
    }

    private static function excerpt(string $text, int $max = 220): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut   = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim(false !== $space && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " ,.;:–-").'…';
    }

    private static function date(mixed $v): ?\DateTimeImmutable
    {
        if (!is_string($v) || '' === trim($v)) {
            return null;
        }
        try {
            return new \DateTimeImmutable(trim($v));
        } catch (\Exception) {
            return null;
        }
    }

    private static function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.($p['host'] ?? 'feer.org.pl').(isset($p['port']) ? ':'.$p['port'] : '');
    }

    private static function absolute(string $url, string $base): string
    {
        $url = trim($url);

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $base.$url : $url;
    }

    private static function isHttpUrl(string $url): bool
    {
        return (bool) preg_match('~^https?://[^\s"<>]+$~i', $url);
    }

    private function key(string $suffix = 'items'): string
    {
        return 'feer_news.'.$suffix.'.'.md5($this->endpoint);
    }
}
