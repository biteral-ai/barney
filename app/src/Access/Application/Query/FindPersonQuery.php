<?php

declare(strict_types=1);

namespace App\Access\Application\Query;

use App\Shared\Application\Bus\Query;

/**
 * Access, Application: one person, by the email they sign in with. Answers a PersonView.
 */
final readonly class FindPersonQuery implements Query
{
	public function __construct(public string $email)
	{
	}
}
