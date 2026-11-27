<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Access\Application\Command\CompleteSetupCommand;
use App\Access\Application\Command\InvitePersonCommand;
use App\Access\Application\Port\Authenticator;
use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Shared\Application\Bus\CommandBus;
use OTPHP\TOTP;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Test support: people who can sign in. Each gets an email of its own, because the limits on
 * sign-in tries are counted per email and outlive a test.
 */
trait People
{
	/**
	 * A person whose setup is complete.
	 *
	 * @return array{email: string, password: string, secret: non-empty-string, recoveryCodes: list<string>}
	 */
	protected static function person(string $name = 'Ada Example'): array
	{
		$container = self::getContainer();
		$commands = $container->get(CommandBus::class);
		$email = bin2hex(random_bytes(6)).'@example.test';
		$password = 'correct horse battery staple';
		$secret = $container->get(Authenticator::class)->newSecret();
		\assert('' !== $secret);

		$token = $commands->dispatch(new InvitePersonCommand($email, $name));
		\assert(\is_string($token));
		$codes = $commands->dispatch(new CompleteSetupCommand($token, $password, $secret, TOTP::createFromSecret($secret)->now()));
		\assert(\is_array($codes));
		$recoveryCodes = [];
		foreach ($codes as $code) {
			\assert(\is_string($code));
			$recoveryCodes[] = $code;
		}

		return ['email' => $email, 'password' => $password, 'secret' => $secret, 'recoveryCodes' => $recoveryCodes];
	}

	/**
	 * Signs a new person in without going through the two steps, for tests about something else.
	 */
	protected static function signIn(KernelBrowser $browser): void
	{
		$person = self::person();
		$browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));
	}

	/**
	 * The code the person's authenticator app shows now.
	 */
	protected static function codeFor(string $secret): string
	{
		\assert('' !== $secret);

		return TOTP::createFromSecret($secret)->now();
	}
}
