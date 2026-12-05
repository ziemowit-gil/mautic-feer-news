<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Service;

use Twig\Environment;

/**
 * HTML (tabele, style inline, WCAG) i wersja tekstowa bloku aktualności.
 */
class FeerNewsRenderer
{
    public const LAYOUT_LIST     = 'list';
    public const LAYOUT_FEATURED = 'featured';

    public function __construct(
        private Environment $twig,
        bool|int|string|null $showImages = true,
        ?string $fallbackText = '',
        ?string $moreUrl = 'https://feer.org.pl/aktualnosci',
    ) {
        // Mautic podaje puste parametry z config/local.php jako null.
        $this->showImages   = null === $showImages ? true : filter_var($showImages, FILTER_VALIDATE_BOOL);
        $this->fallbackText = trim((string) $fallbackText);
        $this->moreUrl      = trim((string) $moreUrl);
    }

    private bool $showImages;
    private string $fallbackText;
    private string $moreUrl;

    /**
     * @param list<NewsItem> $items
     */
    public function html(array $items, string $layout = self::LAYOUT_LIST): string
    {
        if ([] === $items) {
            return '' !== trim($this->fallbackText)
                ? '<p style="margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:24px;color:#1D1D1A;">'.htmlspecialchars($this->fallbackText, ENT_QUOTES, 'UTF-8').'</p>'
                : '';
        }

        return trim($this->twig->render('@MauticFeerNews/Email/'.(self::LAYOUT_FEATURED === $layout ? 'news_featured' : 'news_list').'.html.twig', [
            'items'      => $items,
            'showImages' => $this->showImages,
            'moreUrl'    => $this->moreUrl,
        ]));
    }

    /**
     * @param list<NewsItem> $items
     */
    public function text(array $items, string $layout = self::LAYOUT_LIST): string
    {
        if ([] === $items) {
            return trim($this->fallbackText);
        }

        return trim($this->twig->render('@MauticFeerNews/Email/news_list.txt.twig', [
            'items'    => self::LAYOUT_FEATURED === $layout ? array_slice($items, 0, 1) : $items,
            'featured' => self::LAYOUT_FEATURED === $layout,
            'moreUrl'  => $this->moreUrl,
        ]));
    }
}
