<?php

declare(strict_types=1);

namespace App\Tests\Access\Domain;

use App\Access\Domain\Person\EmailAddress;
use App\Access\Domain\Person\InvitationNotValid;
use App\Access\Domain\Person\Person;
use App\Access\Domain\Person\PersonId;
use PHPUnit\Framework\TestCase;

/**
 * Protects the rules of who can sign in: nobody without a completed setup, a setup link works
 * once and only until it expires, inviting again closes the old access, a recovery code works
 * once.
 */
final class PersonAccessTest extends TestCase
{
	private \DateTimeImmutable $now;

	protected function setUp(): void
	{
		$this->now = new \DateTimeImmutable('2026-11-27 12:00:00', new \DateTimeZone('UTC'));
	}

	public function testAnInvitedPersonCannotSignInUntilTheSetupIsDone(): void
	{
		$person = $this->invited();
		self::assertFalse($person->canSignIn());

		$person->completeSetup('link', 'hash', 'secret', ['code-a'], $this->now);
		self::assertTrue($person->canSignIn());
	}

	public function testASetupLinkWorksOnce(): void
	{
		$person = $this->invited();
		$person->completeSetup('link', 'hash', 'secret', [], $this->now);

		$this->expectException(InvitationNotValid::class);
		$person->completeSetup('link', 'another hash', 'another secret', [], $this->now);
	}

	public function testASetupLinkStopsWorkingWhenItExpires(): void
	{
		$person = $this->invited();
		self::assertTrue($person->hasValidInvitation('link', $this->now->modify('+59 minutes')));
		self::assertFalse($person->hasValidInvitation('link', $this->now->modify('+1 hour')));

		$this->expectException(InvitationNotValid::class);
		$person->completeSetup('link', 'hash', 'secret', [], $this->now->modify('+1 hour'));
	}

	public function testAnotherPersonsLinkDoesNotWork(): void
	{
		$person = $this->invited();

		$this->expectException(InvitationNotValid::class);
		$person->completeSetup('someone elses link', 'hash', 'secret', [], $this->now);
	}

	public function testInvitingAgainClosesTheOldAccess(): void
	{
		$person = $this->invited();
		$person->completeSetup('link', 'hash', 'secret', ['code-a'], $this->now);
		$before = $person->credentialsVersion();

		$person->invite('new link', $this->now->modify('+1 hour'));

		self::assertFalse($person->canSignIn());
		self::assertNull($person->passwordHash());
		self::assertNull($person->authenticatorSecret());
		self::assertSame(0, $person->recoveryCodesLeft());
		self::assertNotSame($before, $person->credentialsVersion());
	}

	public function testARecoveryCodeWorksOnce(): void
	{
		$person = $this->invited();
		$person->completeSetup('link', 'hash', 'secret', ['code-a', 'code-b'], $this->now);

		self::assertTrue($person->useRecoveryCode('code-a'));
		self::assertFalse($person->useRecoveryCode('code-a'));
		self::assertFalse($person->useRecoveryCode('never issued'));
		self::assertSame(1, $person->recoveryCodesLeft());
	}

	private function invited(): Person
	{
		$person = Person::register(PersonId::generate(), EmailAddress::fromString('Ada@Example.test'), 'Ada', $this->now);
		$person->invite('link', $this->now->modify('+1 hour'));

		return $person;
	}
}
