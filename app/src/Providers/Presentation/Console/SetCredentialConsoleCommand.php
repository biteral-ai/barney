<?php

declare(strict_types=1);

namespace App\Providers\Presentation\Console;

use App\Providers\Application\Command\SetProviderCredentialCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Providers, Presentation: `barney:providers:credential <key> [--kind]`. Asks for the credential
 * without showing it (or reads it from standard input when piped), so it never appears in a
 * command line or the shell's history.
 */
#[AsCommand(name: 'barney:providers:credential', description: 'Give a provider its token or key')]
final readonly class SetCredentialConsoleCommand
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(
		SymfonyStyle $io,
		InputInterface $input,
		#[Argument('The provider\'s key (claude)')]
		string $key,
		#[Option('subscription-token (claude setup-token) or api-key')]
		string $kind = 'subscription-token',
	): int {
		$typed = $input->isInteractive() ? $io->askHidden('Paste the '.$kind.' (it is not shown)') : stream_get_contents(\STDIN);
		$credential = \is_string($typed) ? $typed : '';
		try {
			$this->commands->dispatch(new SetProviderCredentialCommand($key, $kind, $credential));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('The credential of "'.$key.'" is stored, encrypted.');

		return Command::SUCCESS;
	}
}
