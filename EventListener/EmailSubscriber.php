<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\EventListener;

use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Event\EmailBuilderEvent;
use Mautic\EmailBundle\Event\EmailSendEvent;
use MauticPlugin\MauticFeerNewsBundle\Service\NewsTokens;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class EmailSubscriber implements EventSubscriberInterface
{
    public function __construct(private NewsTokens $tokens, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_BUILD   => ['onEmailBuild', 0],
            // Przed innymi subskrybentami: wersja tekstowa dostaje tekst, zanim Mautic wstawi tokeny HTML.
            EmailEvents::EMAIL_ON_SEND    => ['onEmailGenerate', 10],
            EmailEvents::EMAIL_ON_DISPLAY => ['onEmailGenerate', 10],
        ];
    }

    public function onEmailBuild(EmailBuilderEvent $event): void
    {
        $tokens = NewsTokens::builderTokens();
        if ($event->tokensRequested(array_keys($tokens))) {
            $event->addTokens($event->filterTokens($tokens));
        }
    }

    public function onEmailGenerate(EmailSendEvent $event): void
    {
        try {
            $html  = (string) $event->getContent();
            $plain = (string) $event->getPlainText();
            $found = $this->tokens->find($html, $plain, (string) $event->getSubject());
            if ([] === $found) {
                return;
            }
            if ('' !== $plain && method_exists($event, 'setPlainText') && [] !== $this->tokens->find($plain)) {
                $event->setPlainText(strtr($plain, $this->tokens->textValues($found)));
            }
            $event->addTokens($this->tokens->htmlValues($found));
        } catch (\Throwable $e) {
            // Wysyłka idzie dalej, token znika.
            $this->logger->error('FEER news: tokeny: '.$e->getMessage(), ['exception' => $e]);
            $event->addTokens(array_fill_keys(array_keys($this->tokens->find((string) $event->getContent())), ''));
        }
    }
}
