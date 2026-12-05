<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Service;

/**
 * Tokeny {feer_news_latest}, {feer_news_latest:N}, {feer_news_featured}: wyszukiwanie i wartości HTML/tekst.
 */
class NewsTokens
{
    public const REGEX = '/\{feer_news_(latest|featured)(?::(\d{1,2}))?\}/';

    public function __construct(
        private FeerNewsApiClient $client,
        private FeerNewsRenderer $renderer,
        int|string|null $defaultLimit = 3,
    ) {
        $this->defaultLimit = is_numeric($defaultLimit) && (int) $defaultLimit > 0 ? (int) $defaultLimit : 3;
    }

    private int $defaultLimit;

    /**
     * @return array<string, string> token => opis w edytorze
     */
    public static function builderTokens(): array
    {
        return [
            '{feer_news_latest}'   => 'Aktualności FEER: 3 najnowsze',
            '{feer_news_latest:5}' => 'Aktualności FEER: 5 najnowszych (liczbę po dwukropku można zmienić)',
            '{feer_news_featured}' => 'Aktualności FEER: wyróżniona, najnowsza',
        ];
    }

    /**
     * @return array<string, array{string, int}> token => [układ, liczba wpisów]
     */
    public function find(string ...$texts): array
    {
        $out = [];
        foreach ($texts as $text) {
            if (!str_contains($text, '{feer_news_') || !preg_match_all(self::REGEX, $text, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as $match) {
                $featured = 'featured' === $match[1];
                $limit    = $featured ? 1 : (isset($match[2]) && '' !== $match[2] ? (int) $match[2] : $this->defaultLimit);
                $out[$match[0]] = [$featured ? FeerNewsRenderer::LAYOUT_FEATURED : FeerNewsRenderer::LAYOUT_LIST, max(1, min(FeerNewsApiClient::MAX_ITEMS, $limit))];
            }
        }

        return $out;
    }

    /**
     * @param array<string, array{string, int}> $found
     *
     * @return array<string, string>
     */
    public function htmlValues(array $found): array
    {
        $out = [];
        foreach ($found as $token => [$layout, $limit]) {
            $out[$token] = $this->renderer->html($this->client->latest($limit), $layout);
        }

        return $out;
    }

    /**
     * @param array<string, array{string, int}> $found
     *
     * @return array<string, string>
     */
    public function textValues(array $found): array
    {
        $out = [];
        foreach ($found as $token => [$layout, $limit]) {
            $out[$token] = $this->renderer->text($this->client->latest($limit), $layout);
        }

        return $out;
    }
}
