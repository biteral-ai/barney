<?php

declare(strict_types=1);

namespace App\Shared\Domain\Identifier;

/**
 * Shared kernel, Domain: the id of a project.
 *
 * It lives in the shared kernel, not in the Projects context, because the project is the scope
 * of everything in Barney: every job, conversation, run and token count belongs to exactly one
 * project, and the interface never shows two projects at once (decision 2026-11-27-stack). Every
 * context therefore names it.
 */
final class ProjectId extends Uuid
{
}
