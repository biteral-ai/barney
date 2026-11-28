<?php

declare(strict_types=1);

namespace App\Jobs\Application;

/**
 * Jobs, Application: what the forms that change a job share, whichever context handles them:
 * renaming, filing, archiving (Jobs) and deleting (Conversations, since the conversation goes
 * with it) are all posted from the same dialogs and menus, with one CSRF token.
 */
final class JobForms
{
	public const string CSRF_ID = 'jobs.manage';
}
