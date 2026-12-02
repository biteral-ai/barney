<?php

declare(strict_types=1);

namespace App\Tests\Access\Presentation;

use App\Access\Application\Port\SecondStep;
use App\Access\Application\Query\ListPeopleQuery;
use App\Access\Application\Query\PeopleView;
use App\Access\Infrastructure\Security\PersonUserProvider;
use App\Shared\Application\Bus\QueryBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects that a stolen session alone cannot hand Barney over: inviting someone (which replaces
 * their access) asks for the code the person's authenticator shows now (their password on an
 * installation that asks for no code), a few wrong tries stop further ones, and a code works once:
 * the one that signed the person in, or confirmed something else, confirms nothing more.
 */
final class ConfirmingWhoYouAreTest extends WebTestCase
{
	use FreshDatabase;
	use FreshLimits;
	use People;

	private KernelBrowser $browser;

	protected function setUp(): void
	{
		$this->browser = self::createClient();
		$this->browser->disableReboot();
		self::resetDatabase(self::getContainer()->get(EntityManagerInterface::class));
		self::resetLimits();
	}

	public function testInvitingSomeoneNeedsTheAuthenticatorsCode(): void
	{
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));

		$this->invite('mallory@example.test', $person['password'], '000000');
		self::assertSelectorExists('.alert-danger', 'The password does not stand in for the code');
		$this->invite('mallory@example.test', '', '');
		self::assertSelectorExists('.alert-danger');
		self::assertCount(1, $this->people(), 'Nobody was invited');

		$this->invite('grace@example.test', '', self::codeFor($person['secret']));
		self::assertSelectorTextContains('.alert-warning', 'grace@example.test', 'The code alone is enough');
		self::assertCount(2, $this->people());
	}

	public function testWithoutAnAuthenticatorThePasswordIsAsked(): void
	{
		self::getContainer()->set(SecondStep::class, new class implements SecondStep {
			public function isRequired(): bool
			{
				return false;
			}
		});
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));

		$this->invite('mallory@example.test', 'not my password', '');
		self::assertSelectorExists('.alert-danger');
		self::assertCount(1, $this->people());

		$this->invite('grace@example.test', $person['password'], '');
		self::assertCount(2, $this->people());
	}

	public function testAFewWrongTriesStopFurtherOnes(): void
	{
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));
		for ($try = 0; $try < 5; ++$try) {
			$this->invite('mallory@example.test', 'guess '.$try, '000000');
		}

		$this->invite('grace@example.test', $person['password'], self::codeFor($person['secret']));
		self::assertSelectorExists('.alert-danger');
		self::assertCount(1, $this->people());
	}

	public function testACodeConfirmsOnceAndTheOneThatSignedInConfirmsNothing(): void
	{
		$person = self::person();
		$code = self::codeFor($person['secret']);
		// Signing in as a browser does: the password, then the authenticator's code.
		$form = $this->browser->request('GET', '/sign-in')->filter('form')->form(['_username' => $person['email'], '_password' => $person['password']]);
		$this->browser->submit($form);
		$form = $this->browser->request('GET', '/sign-in/code')->filter('form')->form();
		$this->browser->request('POST', $form->getUri(), [...$form->getValues(), '_auth_code' => $code]);
		$this->browser->request('GET', '/settings/new/people');
		self::assertResponseIsSuccessful('Signed in');

		$this->invite('mallory@example.test', '', $code);
		self::assertSelectorExists('.alert-danger', 'Whoever read the code typed to sign in must not confirm with it');
		self::assertCount(1, $this->people());
	}

	public function testACodeThatConfirmedOneThingConfirmsNoOther(): void
	{
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));
		$code = self::codeFor($person['secret']);

		$this->invite('grace@example.test', '', $code);
		self::assertCount(2, $this->people());
		$this->invite('mallory@example.test', '', $code);
		self::assertSelectorExists('.alert-danger');
		self::assertCount(2, $this->people(), 'The same code a second time invites nobody');
	}

	private function invite(string $email, string $password, string $code): void
	{
		$token = $this->browser->request('GET', '/settings/new/people')->filter('.workspaceMain form input[name=_token]')->attr('value');
		$this->browser->request('POST', '/settings/new/people', ['_token' => $token, 'email' => $email, 'name' => 'Someone', 'confirm_password' => $password, 'confirm_code' => $code]);
	}

	/**
	 * @return list<mixed>
	 */
	private function people(): array
	{
		return self::getContainer()->get(QueryBus::class)->ask(new ListPeopleQuery(), PeopleView::class)->people;
	}
}
