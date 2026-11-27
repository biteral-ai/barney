<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Shared kernel, Presentation: refuses a form posted without this page's own CSRF token. Every
 * form that changes something carries one (`<input name="_token" value="{{ csrf_token(id) }}">`).
 */
final readonly class FormGuard
{
	public function __construct(private CsrfTokenManagerInterface $tokens)
	{
	}

	public function check(Request $request, string $id): void
	{
		if (!$this->tokens->isTokenValid(new CsrfToken($id, $request->request->getString('_token')))) {
			throw new BadRequestHttpException('The form expired. Reload the page and try again.');
		}
	}
}
