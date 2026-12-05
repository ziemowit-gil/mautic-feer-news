<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFeerNewsBundle\Command;

use MauticPlugin\MauticFeerNewsBundle\Service\FeerNewsApiClient;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'mautic:feer:clear-cache', description: 'Czyści bufor aktualności FEER i (domyślnie) od razu pobiera je na nowo.')]
class ClearNewsCacheCommand extends Command
{
    public function __construct(private FeerNewsApiClient $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('no-warm', null, InputOption::VALUE_NONE, 'Tylko wyczyść, bez ponownego pobrania.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->client->clearCache();
        $io->text('Bufor aktualności wyczyszczony.');
        if ($input->getOption('no-warm')) {
            return Command::SUCCESS;
        }
        $items = $this->client->all();
        if ([] === $items) {
            $io->warning('Nie udało się pobrać aktualności (szczegóły w logu Mautica). Tokeny dadzą tekst zapasowy albo pusty ciąg.');

            return Command::FAILURE;
        }
        $io->success(sprintf('Pobrano %d aktualności. Najnowsza: %s (%s).', count($items), $items[0]->title, $items[0]->date()));

        return Command::SUCCESS;
    }
}
