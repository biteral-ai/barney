<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Console;

use App\Hosts\Application\Command\AddHostCommand;
use App\Hosts\Application\Query\FindHostQuery;
use App\Hosts\Application\Query\HostView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Hosts, Presentation: `lenny:hosts:add <key> <name> <address>`. Adds a work host and prints what
 * to run as root on it, once: create the unix user, let it use Docker, and allow Lenny's key to
 * talk to Docker and nothing else.
 */
#[AsCommand(name: 'lenny:hosts:add', description: 'Add a work host and print how to prepare it')]
final readonly class AddHostConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('Short name, used on the command line (sarge)')]
		string $key,
		#[Argument('Name shown in the interface (Sarge)')]
		string $name,
		#[Argument('Host name or IP address Lenny connects to')]
		string $address,
		#[Option('SSH port')]
		int $port = 22,
		#[Option('Unix user Lenny logs in as')]
		string $user = 'lenny',
	): int {
		try {
			$this->commands->dispatch(new AddHostCommand($key, $name, $address, $port, $user));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$host = $this->queries->ask(new FindHostQuery($key), HostView::class);
		$io->success('Host "'.$key.'" added.');
		$io->writeln('Run this as root on '.$address.' (once). Docker must be installed, and Sysbox for environments:');
		$io->newLine();
		$io->writeln(implode("\n", [
			'id '.$user.' >/dev/null 2>&1 || useradd --create-home --shell /bin/bash '.$user,
			'usermod -aG docker '.$user,
			'install -d -o '.$user.' -g '.$user.' -m 700 /home/'.$user.'/.ssh',
			"echo '".$host->authorizedKeysLine."' >> /home/".$user.'/.ssh/authorized_keys',
			'chown '.$user.':'.$user.' /home/'.$user.'/.ssh/authorized_keys && chmod 600 /home/'.$user.'/.ssh/authorized_keys',
		]));
		$io->newLine();
		$io->writeln('Then trust the machine\'s own key: lenny:hosts:trust '.$key);

		return Command::SUCCESS;
	}
}
