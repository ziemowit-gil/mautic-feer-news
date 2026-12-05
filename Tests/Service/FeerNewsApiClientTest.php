<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Tests\Service;

use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsApiClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FeerNewsApiClientTest extends TestCase
{
    private const JSON = <<<'JSON'
{"data":[
  {"title":"Starszy wpis","slug":"starszy-wpis","excerpt":"<p>Krótko</p>","published_at":"2026-11-01T10:00:00+01:00","image_url":"/storage/1.jpg"},
  {"title":"Nowy wpis","url":"https://feer.org.pl/aktualnosci/nowy","summary":"Opis &amp; więcej","published_at":"2026-12-05T09:00:00+01:00","image":{"url":"https://feer.org.pl/storage/2.jpg"},"category":{"name":"Szkolenia"}},
  {"title":"","slug":"bez-tytulu"}
]}
JSON;

    private const RSS = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:content="http://purl.org/rss/1.0/modules/content/"><channel><title>FEER</title>
<item><title>Power Automate w NGO</title><link>https://feer.org.pl/aktualnosci/power-automate</link><pubDate>Thu, 03 Dec 2026 20:19:00 +0000</pubDate><category>Wydarzenie Partnera</category><description>Szkolenie dla organizacji.</description><media:content url="https://feer.org.pl/storage/362/a.webp" medium="image"/></item>
<item><title>Forum Dostępności</title><link>https://feer.org.pl/aktualnosci/forum</link><pubDate>Mon, 30 Nov 2026 10:00:00 +0000</pubDate><description>Materiał partneraJeżeli masz pytania</description><content:encoded><![CDATA[<div><p>Materiał partnera</p><p>Jeżeli masz <b>pytania</b></p></div>]]></content:encoded></item>
</channel></rss>
XML;

    public function testParsesLaravelJson(): void
    {
        $items = FeerNewsApiClient::parse(self::JSON, 'application/json', 'https://feer.org.pl/api/news');

        self::assertCount(2, $items, 'wpis bez tytułu pominięty');
        self::assertSame('Nowy wpis', $items[0]->title, 'najnowszy pierwszy');
        self::assertSame('05.12.2026', $items[0]->date());
        self::assertSame('Opis & więcej', $items[0]->excerpt);
        self::assertSame('https://feer.org.pl/storage/2.jpg', $items[0]->imageUrl);
        self::assertSame('Szkolenia', $items[0]->category);
        self::assertSame('https://feer.org.pl/aktualnosci/starszy-wpis', $items[1]->url, 'adres ze slug');
        self::assertSame('https://feer.org.pl/storage/1.jpg', $items[1]->imageUrl, 'adres względny zdjęcia');
        self::assertSame('Krótko', $items[1]->excerpt);
    }

    public function testParsesRssFromFeerOrgPl(): void
    {
        $items = FeerNewsApiClient::parse(self::RSS, 'application/rss+xml', 'https://feer.org.pl/aktualnosci/rss.xml');

        self::assertCount(2, $items);
        self::assertSame('Power Automate w NGO', $items[0]->title);
        self::assertSame('https://feer.org.pl/storage/362/a.webp', $items[0]->imageUrl);
        self::assertSame('Wydarzenie Partnera', $items[0]->category);
        self::assertSame('03.12.2026', $items[0]->date());
        self::assertNull($items[1]->imageUrl);
        self::assertSame('Materiał partnera Jeżeli masz pytania', $items[1]->excerpt, 'zajawka z content:encoded, bez sklejonych słów');
    }

    public function testCachesResponse(): void
    {
        $calls  = 0;
        $client = $this->client(function () use (&$calls) {
            ++$calls;

            return new MockResponse(self::JSON, ['response_headers' => ['content-type: application/json']]);
        });

        self::assertCount(1, $client->latest(1));
        self::assertCount(2, $client->latest(5));
        self::assertCount(2, $client->all());
        self::assertSame(1, $calls, 'jedno zapytanie mimo trzech wywołań');

        $client->clearCache();
        $client->all();
        self::assertSame(2, $calls, 'po wyczyszczeniu bufora nowe zapytanie');
    }

    public function testSendsApiKey(): void
    {
        $headers = [];
        $client  = new FeerNewsApiClient(new MockHttpClient(function (string $m, string $u, array $o) use (&$headers) {
            $headers = $o['headers'];

            return new MockResponse(self::JSON);
        }), new ArrayAdapter(), null, 'https://feer.org.pl/api/news', 'tajny', 'X-API-Key');
        $client->all();

        self::assertContains('X-API-Key: tajny', $headers);
    }

    public function testHttp500GivesEmptyListAndLogs(): void
    {
        $logger = $this->logger();
        $client = $this->client(fn () => new MockResponse('błąd', ['http_code' => 500]), $logger);

        self::assertSame([], $client->latest(3));
        self::assertStringContainsString('HTTP 500', implode("\n", $logger->lines));
    }

    public function testTimeoutGivesEmptyList(): void
    {
        $logger = $this->logger();
        $client = $this->client(fn () => throw new TransportException('Idle timeout reached'), $logger);

        self::assertSame([], $client->latest(3));
        self::assertStringContainsString('timeout', implode("\n", $logger->lines));
    }

    public function testEmptyResponseIsAnError(): void
    {
        $logger = $this->logger();
        $client = $this->client(fn () => new MockResponse('{"data":[]}'), $logger);

        self::assertSame([], $client->all());
        self::assertNotEmpty($logger->lines);
    }

    public function testFallsBackToLastGoodResponse(): void
    {
        $cache = new ArrayAdapter();
        $ok    = new FeerNewsApiClient(new MockHttpClient(fn () => new MockResponse(self::RSS)), $cache, null, 'https://feer.org.pl/aktualnosci/rss.xml');
        self::assertCount(2, $ok->all());

        $cache->delete('feer_news.items.'.md5('https://feer.org.pl/aktualnosci/rss.xml')); // bufor wygasł
        $down = new FeerNewsApiClient(new MockHttpClient(fn () => new MockResponse('', ['http_code' => 503])), $cache, null, 'https://feer.org.pl/aktualnosci/rss.xml');

        self::assertCount(2, $down->all(), 'serwer leży → ostatnia udana odpowiedź');
    }

    public function testTimeoutOptionIsPassed(): void
    {
        $options = [];
        $client  = new FeerNewsApiClient(new MockHttpClient(function (string $m, string $u, array $o) use (&$options) {
            $options = $o;

            return new MockResponse(self::RSS);
        }), new ArrayAdapter(), null, 'https://feer.org.pl/aktualnosci/rss.xml', timeout: 5.0);
        $client->all();

        self::assertSame(5.0, (float) $options['timeout']);
        self::assertSame(5.0, (float) $options['max_duration']);
    }

    public function testNullParametersFromMauticUseDefaults(): void
    {
        $url    = null;
        $client = new FeerNewsApiClient(new MockHttpClient(function (string $m, string $u) use (&$url) {
            $url = $u;

            return new MockResponse(self::RSS);
        }), new ArrayAdapter(), null, null, null, null, null, null);

        self::assertCount(2, $client->all());
        self::assertSame('https://feer.org.pl/aktualnosci/rss.xml', $url);
    }

    private function client(callable $responder, ?AbstractLogger $logger = null): FeerNewsApiClient
    {
        return new FeerNewsApiClient(new MockHttpClient($responder), new ArrayAdapter(), $logger, 'https://feer.org.pl/api/news');
    }

    private function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = $level.': '.$message;
            }
        };
    }
}
