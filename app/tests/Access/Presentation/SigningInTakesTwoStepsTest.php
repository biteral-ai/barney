<?php

declare(strict_types=1);

namespace App\Tests\Access\Presentation;

use App\Access\Application\Command\InvitePersonCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Tests\Support\FreshDatabase;
use App\Tests\Support\FreshLimits;
use App\Tests\Support\People;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Protects Barney's door: nothing but the health check, the sign-in page and a valid setup link
 * answers a stranger; a password alone opens nothing; the second step takes the authenticator's
 * code or a recovery code once, and only a few tries; and a person who is invited again loses
 * the access they had.
 */
final class SigningInTakesTwoStepsTest extends WebTestCase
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

	public function testAStrangerReachesNothingButTheDoor(): void
	{
		foreach (['/', '/jobs/0193d0a0-0000-7000-8000-000000000000', '/sign-in/code'] as $address) {
			$this->browser->request('GET', $address);
			self::assertResponseRedirects('/sign-in', null, $address.' must send a stranger to the sign-in page');
		}
		$this->browser->request('POST', '/projects/choose');
		self::assertResponseRedirects('/sign-in');

		$this->browser->request('GET', '/health');
		self::assertResponseIsSuccessful();
		$this->browser->request('GET', '/sign-in');
		self::assertResponseIsSuccessful();
		$this->browser->request('GET', '/setup/'.str_repeat('0', 64));
		self::assertResponseStatusCodeSame(404);
	}

	public function testAPasswordAloneOpensNothing(): void
	{
		$person = self::person();
		$this->passwordStep($person['email'], $person['password']);

		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in/code', null, 'With only the password given, Barney must not open');
	}

	public function testTheAuthenticatorsCodeOpensBarney(): void
	{
		$person = self::person();
		$this->passwordStep($person['email'], $person['password']);

		$this->codeStep('000000');
		self::assertResponseRedirects('/sign-in/code', null, 'A wrong code must be refused');

		$this->codeStep(self::codeFor($person['secret']));
		self::assertResponseRedirects('/');
		$this->browser->followRedirect();
		self::assertResponseIsSuccessful();
	}

	public function testAWrongPasswordIsRefusedWithoutSayingWhy(): void
	{
		$person = self::person();
		$this->passwordStep($person['email'], 'not the password at all');
		self::assertResponseRedirects('/sign-in');
		$wrongPassword = $this->browser->followRedirect()->filter('.alert')->text();

		$this->passwordStep('nobody-'.$person['email'], $person['password']);
		self::assertResponseRedirects('/sign-in');
		$unknownEmail = $this->browser->followRedirect()->filter('.alert')->text();

		self::assertSame($wrongPassword, $unknownEmail, 'The page must not tell whether the email exists');
	}

	public function testChangingAddressDoesNotGiveMorePasswordTries(): void
	{
		$person = self::person();
		for ($try = 1; $try <= 20; ++$try) {
			$this->browser->setServerParameter('REMOTE_ADDR', '192.0.2.'.$try);
			$this->passwordStep($person['email'], 'guess number '.$try);
		}

		$this->browser->setServerParameter('REMOTE_ADDR', '198.51.100.7');
		$this->passwordStep($person['email'], $person['password']);
		self::assertResponseRedirects('/sign-in', null, 'The account has run out of tries, whatever the address');
		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in');
	}

	public function testARecoveryCodeOpensBarneyOnce(): void
	{
		$person = self::person();
		$code = $person['recoveryCodes'][0];

		$this->passwordStep($person['email'], $person['password']);
		$this->codeStep(strtolower(str_replace('-', ' ', $code)));
		self::assertResponseRedirects('/', null, 'A recovery code must be accepted however it is typed');

		$this->browser->restart();
		$this->passwordStep($person['email'], $person['password']);
		$this->codeStep($code);
		self::assertResponseRedirects('/sign-in/code', null, 'A spent recovery code must be refused');
	}

	public function testOnlyAFewCodesCanBeTried(): void
	{
		$person = self::person();
		$this->passwordStep($person['email'], $person['password']);
		for ($try = 0; $try < 5; ++$try) {
			$this->codeStep('000000');
		}

		$this->codeStep(self::codeFor($person['secret']));
		self::assertResponseRedirects('/sign-in/code', null, 'After five wrong codes even the right one must wait');
		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in/code');
	}

	public function testASetupLinkSetsUpAccessAndThenStopsWorking(): void
	{
		$token = self::getContainer()->get(CommandBus::class)->dispatch(new InvitePersonCommand('grace@example.test', 'Grace Example'));
		self::assertIsString($token);

		$page = $this->browser->request('GET', '/setup/'.$token);
		self::assertResponseIsSuccessful();
		self::assertSelectorTextContains('body', 'Grace Example');
		$secret = str_replace(' ', '', $page->filter('code')->text());
		self::assertNotSame('', $secret);

		$form = $page->filter('form')->form(['password' => 'short', 'password_again' => 'short', 'code' => self::codeFor($secret)]);
		$this->browser->submit($form);
		self::assertSelectorExists('.alert-danger', 'A short password must be refused');

		$form = $this->browser->getCrawler()->filter('form')->form(['password' => 'four unrelated words here', 'password_again' => 'four unrelated words here', 'code' => '000000']);
		$this->browser->submit($form);
		self::assertSelectorExists('.alert-danger', 'A wrong authenticator code must be refused');
		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in', null, 'A refused setup signs nobody in');
		$this->browser->request('GET', '/setup/'.$token);

		$form = $this->browser->getCrawler()->filter('form')->form(['password' => 'four unrelated words here', 'password_again' => 'four unrelated words here', 'code' => self::codeFor($secret)]);
		$done = $this->browser->submit($form);
		self::assertResponseIsSuccessful();
		self::assertCount(10, $done->filter('li'), 'The recovery codes are shown');
		$file = rawurldecode(substr((string) $done->filter('a[download]')->attr('href'), \strlen('data:text/plain;charset=utf-8,')));
		self::assertSame($done->filter('li')->each(static fn ($code): string => trim($code->text())), explode("\n", trim($file)), 'the codes can be saved as a text file, one per line');
		$this->browser->request('GET', '/');
		self::assertResponseIsSuccessful('A completed setup signs the person in, past the second step: its form has just checked the code');
		$this->browser->restart();

		$this->browser->request('GET', '/setup/'.$token);
		self::assertResponseStatusCodeSame(404, 'A used setup link must be dead');

		$this->passwordStep('grace@example.test', 'four unrelated words here');
		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in/code', null, 'The new password must be accepted and the second step asked');
	}

	public function testInvitingAgainClosesAnOpenSession(): void
	{
		$person = self::person();
		$this->passwordStep($person['email'], $person['password']);
		$this->codeStep(self::codeFor($person['secret']));
		$this->browser->request('GET', '/');
		self::assertResponseIsSuccessful();

		self::getContainer()->get(CommandBus::class)->dispatch(new InvitePersonCommand($person['email']));

		$this->browser->request('GET', '/');
		self::assertResponseRedirects('/sign-in', null, 'The session opened with the old credentials must be closed');
		$this->passwordStep($person['email'], $person['password']);
		self::assertResponseRedirects('/sign-in', null, 'The old password must not work any more');
	}

	private function passwordStep(string $email, string $password): void
	{
		$form = $this->browser->request('GET', '/sign-in')->filter('form')->form(['_username' => $email, '_password' => $password]);
		$this->browser->submit($form);
	}

	/**
	 * Sends the code as a browser does: the step's form holds two fields of that name, the code's
	 * boxes and the recovery code's (disabled until asked for), which the crawler cannot tell apart.
	 */
	private function codeStep(string $code): void
	{
		$form = $this->browser->request('GET', '/sign-in/code')->filter('form')->form();
		$this->browser->request('POST', $form->getUri(), [...$form->getValues(), '_auth_code' => $code]);
	}
}
