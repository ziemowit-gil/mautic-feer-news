<?php

declare(strict_types=1);

use Mautic\CoreBundle\DependencyInjection\MauticCoreExtension;
use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsApiClient;
use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsRenderer;
use MauticPlugin\MauticFeerNewsBundle\Service\NewsTokens;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->public();

    $excludes = array_merge(MauticCoreExtension::DEFAULT_EXCLUDES, ['Tests', 'vendor', 'Service/NewsItem.php']);

    $services->load('MauticPlugin\\MauticFeerNewsBundle\\', '../')
        ->exclude('../{'.implode(',', $excludes).'}');

    $services->set(FeerNewsApiClient::class)
        ->arg('$endpoint', '%mautic.feer_news_endpoint%')
        ->arg('$apiKey', '%mautic.feer_news_api_key%')
        ->arg('$authHeader', '%mautic.feer_news_auth_header%')
        ->arg('$ttl', '%mautic.feer_news_cache_ttl%')
        ->arg('$timeout', '%mautic.feer_news_timeout%');

    $services->set(FeerNewsRenderer::class)
        ->arg('$showImages', '%mautic.feer_news_show_images%')
        ->arg('$fallbackText', '%mautic.feer_news_fallback_text%')
        ->arg('$moreUrl', '%mautic.feer_news_more_url%');

    $services->set(NewsTokens::class)
        ->arg('$defaultLimit', '%mautic.feer_news_default_limit%');
};
