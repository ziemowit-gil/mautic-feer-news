<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Tests\Service;

use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsApiClient;
use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsRenderer;
use MauticPlugin\MauticFeerNewsBundle\Service\NewsItem;
use MauticPlugin\MauticFeerNewsBundle\Service\NewsTokens;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class FeerNewsRendererTest extends TestCase
{
    private function renderer(string $fallback = ''): FeerNewsRenderer
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__.'/../../Resources/views', 'MauticFeerNews');

        return new FeerNewsRenderer(new Environment($loader, ['strict_variables' => true]), true, $fallback);
    }

    /**
     * @return list<NewsItem>
     */
    private function items(): array
    {
        return [
            new NewsItem('Szkolenie <WCAG> & dostępność', 'https://feer.org.pl/aktualnosci/a', 'Zajawka', new \DateTimeImmutable('2026-12-05 09:00', new \DateTimeZone('Europe/Warsaw')), 'https://feer.org.pl/storage/a.jpg', 'Szkolenia'),
            new NewsItem('Drugi wpis', 'https://feer.org.pl/aktualnosci/b'),
        ];
    }

    public function testListHtmlIsAccessibleAndEmailSafe(): void
    {
        $html = $this->renderer()->html($this->items());

        self::assertStringContainsString('role="presentation"', $html);
        self::assertStringContainsString('alt="Szkolenie &lt;WCAG&gt; &amp; dostępność"', $html, 'alt z tytułem, escapowany');
        self::assertStringContainsString('Czytaj więcej: Szkolenie &lt;WCAG&gt; &amp; dostępność', $html);
        self::assertStringContainsString('Czytaj więcej: Drugi wpis', $html);
        self::assertStringContainsString('05.12.2026', $html);
        self::assertStringNotContainsString('display:flex', $html);
        self::assertStringNotContainsString('display:grid', $html);
        self::assertSame(1, substr_count($html, '<img'), 'wpis bez zdjęcia bez <img>');
    }

    public function testFeaturedShowsOnlyFirst(): void
    {
        $html = $this->renderer()->html($this->items(), FeerNewsRenderer::LAYOUT_FEATURED);

        self::assertStringContainsString('<h2', $html);
        self::assertStringNotContainsString('Drugi wpis', $html);
    }

    public function testPlainText(): void
    {
        $text = $this->renderer()->text($this->items());

        self::assertStringContainsString("Szkolenie <WCAG> & dostępność\n05.12.2026 · Szkolenia", $text);
        self::assertStringContainsString('Czytaj więcej: https://feer.org.pl/aktualnosci/b', $text);
        self::assertStringNotContainsString('<', str_replace('<WCAG>', '', $text));
    }

    public function testFallback(): void
    {
        self::assertSame('', $this->renderer()->html([]));
        self::assertStringContainsString('Aktualności na feer.org.pl', $this->renderer('Aktualności na feer.org.pl')->html([]));
        self::assertSame('Aktualności na feer.org.pl', $this->renderer('Aktualności na feer.org.pl')->text([]));
    }

    public function testTokens(): void
    {
        $rss = '<?xml version="1.0"?><rss version="2.0"><channel>'
            .implode('', array_map(static fn ($i) => "<item><title>Wpis $i</title><link>https://feer.org.pl/aktualnosci/$i</link><pubDate>0$i Nov 2026 10:00:00 +0000</pubDate></item>", range(1, 6)))
            .'</channel></rss>';
        $client = new FeerNewsApiClient(new MockHttpClient(fn () => new MockResponse($rss)), new ArrayAdapter());
        $tokens = new NewsTokens($client, $this->renderer());

        $found = $tokens->find('<p>{feer_news_latest}</p>{feer_news_latest:5}', 'tekst {feer_news_featured} {feer_news_latest:99}');
        self::assertSame(['list', 3], $found['{feer_news_latest}']);
        self::assertSame(['list', 5], $found['{feer_news_latest:5}']);
        self::assertSame(['featured', 1], $found['{feer_news_featured}']);
        self::assertSame(['list', FeerNewsApiClient::MAX_ITEMS], $found['{feer_news_latest:99}']);

        $html = $tokens->htmlValues($found);
        self::assertSame(3, substr_count($html['{feer_news_latest}'], 'Czytaj więcej:'));
        self::assertSame(5, substr_count($html['{feer_news_latest:5}'], 'Czytaj więcej:'));
        self::assertStringContainsString('Wpis 6', $html['{feer_news_featured}']);

        $text = $tokens->textValues($found);
        self::assertStringContainsString('Czytaj więcej: https://feer.org.pl/aktualnosci/6', $text['{feer_news_latest}']);
        self::assertSame([], $tokens->find('bez tokenów'));
    }
}
