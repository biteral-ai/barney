<?php

declare(strict_types=1);

namespace App\Access\Presentation\Http;

use App\Access\Application\Command\CompleteSetupCommand;
use App\Access\Application\Command\CompleteSetupHandler;
use App\Access\Application\Command\PasswordTooWeak;
use App\Access\Application\Command\WrongAuthenticatorCode;
use App\Access\Application\Port\Authenticator;
use App\Access\Application\Port\SecondStep;
use App\Access\Application\Query\InvitationView;
use App\Access\Application\Query\ShowInvitationQuery;
use App\Access\Domain\Person\InvitationNotValid;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Access, Presentation: the page a setup link opens. The invited person chooses a password, adds
 * the secret shown as a QR code to an authenticator app and proves it with a code; they are then
 * signed in, both steps having just been proved on this form, and shown their recovery codes, once.
 *
 * The secret proposed to the person is kept in their session between showing the page and
 * receiving the form, so that the code they type is checked against the secret they scanned. The
 * pages are never cached and send no referrer, because the address itself is the invitation.
 */
final readonly class SetupController
{
	public const string CSRF_ID = 'access.setup';
	private const string SESSION_KEY = 'access.setup.secret';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private Authenticator $authenticator,
		private CsrfTokenManagerInterface $csrf,
		#[Autowire(service: 'limiter.setup_link')]
		private RateLimiterFactoryInterface $limiters,
		private Environment $twig,
		private Security $security,
		/** @var UserProviderInterface<\Symfony\Component\Security\Core\User\UserInterface> */
		#[Autowire(service: 'security.user.provider.concrete.people')]
		private UserProviderInterface $people,
	) {
	}

	#[Route('/setup/{token}', name: 'access_setup', requirements: ['token' => '[0-9a-f]{64}'], methods: ['GET', 'POST'])]
	public function __invoke(Request $request, string $token): Response
	{
		if (!$this->limiters->create((string) $request->getClientIp())->consume()->isAccepted()) {
			throw new TooManyRequestsHttpException();
		}
		try {
			$invitation = $this->queries->ask(new ShowInvitationQuery($token), InvitationView::class);
		} catch (InvitationNotValid) {
			throw new NotFoundHttpException('This setup link is not valid.');
		}

		$session = $request->getSession();
		$marker = hash('sha256', $token);
		$held = $session->get(self::SESSION_KEY);
		$secret = \is_array($held) && ($held['for'] ?? null) === $marker ? ($held['secret'] ?? null) : null;
		if (!\is_string($secret) || '' === $secret) {
			$secret = $this->authenticator->newSecret();
			$session->set(self::SESSION_KEY, ['for' => $marker, 'secret' => $secret]);
		}

		$problem = null;
		if ($request->isMethod('POST')) {
			if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
				throw new BadRequestHttpException('The form expired. Reload the page and try again.');
			}
			$password = $request->request->getString('password');
			if ($password !== $request->request->getString('password_again')) {
				$problem = 'access.setup.problem.passwords_differ';
			} else {
				try {
					$codes = $this->commands->dispatch(new CompleteSetupCommand($token, $password, $secret, $request->request->getString('code')));
					$session->remove(self::SESSION_KEY);
					$this->security->login($this->people->loadUserByIdentifier($invitation->email), 'form_login', 'main', [], [SecondStep::DONE_AT_SETUP => true]);

					return $this->page('access/setup-done.html.twig', ['codes' => $codes]);
				} catch (PasswordTooWeak) {
					$problem = 'access.setup.problem.password_too_short';
				} catch (WrongAuthenticatorCode) {
					$problem = 'access.setup.problem.wrong_code';
				} catch (InvitationNotValid) {
					throw new NotFoundHttpException('This setup link is not valid.');
				}
			}
		}

		$qr = new Builder(writer: new SvgWriter(), data: $this->authenticator->enrolmentUri($secret, $invitation->email), size: 220, margin: 0);

		return $this->page('access/setup.html.twig', [
			'invitation' => $invitation,
			'secret' => implode(' ', str_split($secret, 4)),
			'qr' => $qr->build()->getDataUri(),
			'problem' => $problem,
			'minimumPasswordLength' => CompleteSetupHandler::MINIMUM_PASSWORD_LENGTH,
		]);
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function page(string $template, array $context): Response
	{
		$response = new Response($this->twig->render($template, $context));
		$response->headers->set('Cache-Control', 'no-store');
		$response->headers->set('Referrer-Policy', 'no-referrer');

		return $response;
	}
}
