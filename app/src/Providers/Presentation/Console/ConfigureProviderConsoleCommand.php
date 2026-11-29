<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Console;

use App\Providers\Application\Command\ConfigureProviderCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Providers, Presentation: `barney:providers:configure <key> <version> [--kind] [--model]`. Adds a
 * provider or pins another version of its program.
 */
#[AsCommand(name: 'barney:providers:configure', description: 'Add an AI provider or pin its version')]
final readonly class ConfigureProviderConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('Short name (claude)')]
		string $key,
		#[Argument('The program\'s version to pin (2.1.289)')]
		string $version,
		#[Option('Which program: claude-code or opencode-google')]
		string $kind = 'claude-code',
		#[Option('The model to use; the program\'s default when left out')]
		?string $model = null,
	): int {
		try {
			$this->commands->dispatch(new ConfigureProviderCommand($key, $kind, $version, $model));
		} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('Provider "'.$key.'" pins '.$kind.' '.$version.'. Environments get it when they are created again.');

		return Command::SUCCESS;
	}
}
