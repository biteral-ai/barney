<?php

declare(strict_types=1);

namespace App\Tests\Access\Presentation;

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
 * their access) asks for the person's password and authenticator code again, and a few wrong tries
 * stop further ones.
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

	public function testInvitingSomeoneNeedsThePasswordAndTheCode(): void
	{
		$person = self::person();
		$this->browser->loginUser(self::getContainer()->get(PersonUserProvider::class)->loadUserByIdentifier($person['email']));

		$this->invite('mallory@example.test', $person['password'], '000000');
		self::assertSelectorExists('.alert-danger');
		$this->invite('mallory@example.test', 'not my password', self::codeFor($person['secret']));
		self::assertSelectorExists('.alert-danger');
		self::assertCount(1, $this->people(), 'Nobody was invited');

		$this->invite('grace@example.test', $person['password'], self::codeFor($person['secret']));
		self::assertSelectorTextContains('.alert-warning', 'grace@example.test');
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
