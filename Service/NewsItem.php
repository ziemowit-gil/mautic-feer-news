<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Service;

final class NewsItem
{
    public function __construct(
        public readonly string $title,
        public readonly string $url,
        public readonly string $excerpt = '',
        public readonly ?\DateTimeImmutable $publishedAt = null,
        public readonly ?string $imageUrl = null,
        public readonly ?string $category = null,
    ) {
    }

    /** Data po polsku, np. 05.12.2026. */
    public function date(): string
    {
        return null !== $this->publishedAt ? $this->publishedAt->setTimezone(new \DateTimeZone('Europe/Warsaw'))->format('d.m.Y') : '';
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'title'        => $this->title,
            'url'          => $this->url,
            'excerpt'      => $this->excerpt,
            'published_at' => $this->publishedAt?->format(\DateTimeInterface::ATOM),
            'image_url'    => $this->imageUrl,
            'category'     => $this->category,
        ];
    }

    /**
     * @param array<string, mixed> $a
     */
    public static function fromArray(array $a): self
    {
        $date = null;
        if (is_string($a['published_at'] ?? null) && '' !== $a['published_at']) {
            try {
                $date = new \DateTimeImmutable($a['published_at']);
            } catch (\Exception) {
            }
        }

        return new self((string) ($a['title'] ?? ''), (string) ($a['url'] ?? ''), (string) ($a['excerpt'] ?? ''), $date,
            isset($a['image_url']) ? (string) $a['image_url'] : null, isset($a['category']) ? (string) $a['category'] : null);
    }
}
