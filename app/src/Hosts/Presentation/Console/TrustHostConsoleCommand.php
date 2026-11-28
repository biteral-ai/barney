<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Console;

use App\Hosts\Application\Command\TrustHostKeyCommand;
use App\Hosts\Application\Port\ScannedHostKey;
use App\Hosts\Application\Query\ScanHostKeyQuery;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Hosts, Presentation: `barney:hosts:trust <key>`. Shows the fingerprint of the key the machine
 * answers with and trusts it only when it matches the one the machine itself prints
 * (`ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`), typed or confirmed by the owner.
 */
#[AsCommand(name: 'barney:hosts:trust', description: 'Check and trust a work host\'s own SSH key')]
final readonly class TrustHostConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('The host\'s key (sarge)')]
		string $key,
		#[Option('The fingerprint the machine itself shows; trusted without asking when it matches')]
		?string $fingerprint = null,
	): int {
		try {
			$scanned = $this->queries->ask(new ScanHostKeyQuery($key), ScannedHostKey::class);
		} catch (DomainException|\RuntimeException $failed) {
			$io->error($failed->getMessage());

			return Command::FAILURE;
		}
		$io->writeln('The machine answers with the key '.$scanned->fingerprint);
		if (null !== $fingerprint) {
			if (!hash_equals($scanned->fingerprint, trim($fingerprint))) {
				$io->error('That is not the fingerprint you gave. Nothing was trusted.');

				return Command::FAILURE;
			}
		} elseif (!$io->confirm('Does the machine itself show this fingerprint (ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub)?', false)) {
			$io->warning('Nothing was trusted.');

			return Command::FAILURE;
		}
		try {
			$this->commands->dispatch(new TrustHostKeyCommand($key, $scanned->key, $scanned->fingerprint));
		} catch (DomainException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		$io->success('The key of "'.$key.'" is trusted. Check the host with barney:hosts:check '.$key);

		return Command::SUCCESS;
	}
}
