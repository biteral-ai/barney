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
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Access, Presentation: `barney:install <email> <name>`, the one command a new installation needs.
 *
 * It makes this installation's keys (`APP_SECRET`, `BARNEY_SECRETS_KEY`) in `.env.local` when they
 * are missing, and never replaces them; brings the database up to date; and prints the first
 * person's setup link. Everything else (hosts, providers, projects) is then done from Barney's
 * Settings. Safe to run again: with its keys and database in place it only prints a new link.
 */
#[AsCommand(name: 'barney:install', description: 'Prepare a new installation and print the first person\'s setup link')]
final readonly class InstallConsoleCommand
{
	public function __construct(
		private CommandBus $commands,
		private UrlGeneratorInterface $urls,
		#[Autowire('%kernel.project_dir%')]
		private string $projectDir,
	) {
	}

	public function __invoke(
		SymfonyStyle $io,
		#[Argument('Your email address, to sign in with')]
		string $email,
		#[Argument('Your name')]
		string $name,
	): int {
		$local = $this->projectDir.'/.env.local';
		$existing = is_file($local) ? (string) file_get_contents($local) : '';
		$missing = [];
		if (1 !== preg_match('/^APP_SECRET=\S+/m', $existing)) {
			$missing[] = 'APP_SECRET='.bin2hex(random_bytes(32));
		}
		if (1 !== preg_match('/^BARNEY_SECRETS_KEY=\S+/m', $existing)) {
			$missing[] = 'BARNEY_SECRETS_KEY='.base64_encode(random_bytes(32));
		}
		if ([] !== $missing) {
			$header = '' === $existing ? "# This installation's own keys (barney:install). Never commit this file; losing\n# BARNEY_SECRETS_KEY makes every stored secret unreadable.\n" : "\n";
			if (false === file_put_contents($local, $header.implode("\n", $missing)."\n", \FILE_APPEND)) {
				$io->error('Could not write '.$local.'.');

				return Command::FAILURE;
			}
			chmod($local, 0o600);
			$io->writeln('Made this installation\'s keys in .env.local. Keep a copy somewhere safe.');
			// The keys are read when the application starts: the rest runs in a fresh process.
			$rest = new Process(['php', 'bin/console', 'barney:install', $email, $name], $this->projectDir, null, null, 600);
			$rest->run(static function (string $type, string $output) use ($io): void {
				$io->write($output);
			});

			return (int) $rest->getExitCode();
		}

		if (!is_dir($this->projectDir.'/var/data') && !mkdir($this->projectDir.'/var/data', 0o755, true)) {
			$io->error('Could not make the database folder var/data.');

			return Command::FAILURE;
		}
		$migrate = new Process(['php', 'bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'], $this->projectDir, null, null, 600);
		if (0 !== $migrate->run()) {
			$io->error('The database could not be brought up to date: '.$migrate->getErrorOutput());

			return Command::FAILURE;
		}
		$io->writeln('The database is up to date.');

		try {
			$token = $this->commands->dispatch(new InvitePersonCommand($email, $name));
		} catch (DomainException|\InvalidArgumentException $refused) {
			$io->error($refused->getMessage());

			return Command::FAILURE;
		}
		\assert(\is_string($token));
		$io->success('Barney is installed.');
		$io->writeln('Open this link within the hour to choose your password and add your authenticator app:');
		$io->newLine();
		$io->writeln($this->urls->generate('access_setup', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL));
		$io->newLine();
		$io->writeln('Then sign in and open Settings: add a work host, an AI provider and your first project.');

		return Command::SUCCESS;
	}
}
