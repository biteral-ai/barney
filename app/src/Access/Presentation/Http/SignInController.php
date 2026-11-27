<?php

declare(strict_types=1);

namespace App\Access\Presentation\Http;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Twig\Environment;

/**
 * Access, Presentation: the sign-in page, the first of the two steps (email and password). The
 * form posts back to this address, where the firewall checks it (config/packages/security.yaml);
 * this controller only ever draws the page.
 */
final readonly class SignInController
{
	public function __construct(
		private AuthenticationUtils $authentication,
		private AuthorizationCheckerInterface $authorization,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
	) {
	}

	#[Route('/sign-in', name: 'access_sign_in', methods: ['GET', 'POST'])]
	public function __invoke(): Response
	{
		if ($this->authorization->isGranted('ROLE_USER')) {
			return new RedirectResponse($this->urls->generate('items_inbox'));
		}
		$error = $this->authentication->getLastAuthenticationError();

		return new Response($this->twig->render('access/sign-in.html.twig', [
			'email' => $this->authentication->getLastUsername(),
			'error' => $error,
		]));
	}
}
