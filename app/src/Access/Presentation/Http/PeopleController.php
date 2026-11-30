<?php

declare(strict_types=1);

namespace App\Access\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Access\Application\Command\InvitePersonCommand;
use App\Access\Application\Query\ListPeopleQuery;
use App\Access\Application\Query\PeopleView;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Access, Presentation: Settings, People. Lists who may sign in; inviting someone (or inviting
 * them again, which is how a lost phone or password is handled) is its own page, behind a button
 * (a section never opens on a form). The setup link is shown once, on the page that made it, and
 * never stored.
 */
final readonly class PeopleController
{
	public const string CSRF_ID = 'settings.people.invite';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private Security $security,
	) {
	}

	#[Route('/settings/people', name: 'settings_people', methods: ['GET'])]
	public function __invoke(): Response
	{
		return $this->page(false, null, null, null);
	}

	#[Route('/settings/new/people', name: 'settings_people_new', methods: ['GET', 'POST'])]
	public function invite(Request $request): Response
	{
		$link = null;
		$problem = null;
		$invited = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			$email = $request->request->getString('email');
			try {
				// Inviting someone again replaces their access: a session alone must not do it.
				$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
				$token = $this->commands->dispatch(new InvitePersonCommand($email, $request->request->getString('name')));
				\assert(\is_string($token));
				$link = $this->urls->generate('access_setup', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
				$invited = $email;
			} catch (DomainException|\InvalidArgumentException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page(true, $link, $invited, $problem);
	}

	private function page(bool $inviting, ?string $link, ?string $invited, ?string $problem): Response
	{
		$response = new Response($this->twig->render('settings/people.html.twig', [
			'people' => $this->queries->ask(new ListPeopleQuery(), PeopleView::class)->people,
			'inviting' => $inviting,
			'link' => $link,
			'invited' => $invited,
			'problem' => $problem,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}
}
