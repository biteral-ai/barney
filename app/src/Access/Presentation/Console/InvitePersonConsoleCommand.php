<?php

declare(strict_types=1);

namespace App\Access\Presentation\Console;

use App\Access\Application\Command\InvitePersonCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Access, Presentation: `barney:access:invite <email> [name]`. Prints a one-time setup link for a
 * new person, or for someone who lost their password or their phone (their old access stops
 * working at once). Whoever can run this command on the machine can let someone in, which is the
 * intended way in until people are managed from the Settings screen.
 */
#[AsCommand(name: 'barney:access:invite', description: 'Print a one-time setup link for a person')]
final readonly class InvitePersonConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private UrlGeneratorInterface $urls,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The email address the person signs in with')]
		string $email,
		#[Argument('Their name, needed for a new person')]
		?string $name = null,
	): int {
		try {
			$token = $this->commands->dispatch(new InvitePersonCommand($email, $name));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		\assert(\is_string($token));
		$io->writeln($this->urls->generate('access_setup', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));
		$io->note('The link works once, for one hour. Anything this person signed in with before has stopped working.');

		return Command::SUCCESS;
	}
}
