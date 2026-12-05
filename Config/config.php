<?php

declare(strict_types=1);

return [
    'name'        => 'Aktualności FEER w mailach',
    'description' => 'Tokeny {feer_news_latest}, {feer_news_latest:N} i {feer_news_featured}: najnowsze aktualności z feer.org.pl w treści maila (HTML i wersja tekstowa), z buforowaniem.',
    'version'     => '1.0.0',
    'author'      => 'Fundacja FEER',

    // Nadpisanie w config/local.php Mautica.
    'parameters' => [
        // JSON (lista albo {data: […]}) albo kanał RSS 2.0. feer.org.pl ma dziś tylko RSS.
        'feer_news_endpoint'      => 'https://feer.org.pl/aktualnosci/rss.xml',
        // Klucz API, jeśli endpoint go wymaga. Nagłówek: Authorization (Bearer <klucz>) albo np. X-API-Key.
        'feer_news_api_key'       => '',
        'feer_news_auth_header'   => 'Authorization',
        'feer_news_cache_ttl'     => 1800,
        'feer_news_timeout'       => 5,
        'feer_news_default_limit' => 3,
        'feer_news_show_images'   => true,
        // Tekst w miejscu tokenu, gdy aktualności nie da się pobrać (pusty = nic).
        'feer_news_fallback_text' => '',
        'feer_news_more_url'      => 'https://feer.org.pl/aktualnosci',
    ],
];
