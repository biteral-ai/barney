<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Console;

use App\Environments\Application\Command\ConfigureEnvironmentCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Environments, Presentation: `barney:environments:configure <project> <host> <repository>`.
 * Describes a project's environment until the Settings screen can.
 */
#[AsCommand(name: 'barney:environments:configure', description: 'Describe a project\'s environment')]
final readonly class ConfigureEnvironmentConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	/**
	 * @param list<string> $package
	 * @param list<string> $limit
	 */
	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The project\'s key (litmind)')]
		string $project,
		#[Argument('The work host\'s key (sarge)')]
		string $host,
		#[Argument('The repository: its page on GitHub, GitLab or Bitbucket, or its SSH address (user@server:path/to/name.git)')]
		string $repository,
		#[Option('An extra Debian package the project\'s tooling needs (repeat for more)')]
		array $package = [],
		#[Option('A limit the project\'s services need, like memlock=-1:-1 (repeat for more)')]
		array $limit = [],
		#[Option('The project\'s setup command, run once in the clone (make init)')]
		?string $setup = null,
		#[Option('The project\'s start command (make start)')]
		?string $start = null,
		#[Option('The AI provider whose program the environment carries (claude)')]
		?string $provider = null,
	): int {
		try {
			$this->commands->dispatch(new ConfigureEnvironmentCommand($project, $host, $repository, $package, $limit, $setup, $start, $provider));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('The environment of "'.$project.'" is described. See where it stands with barney:environments:show '.$project);

		return Command::SUCCESS;
	}
}
