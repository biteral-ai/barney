<?php

declare(strict_types=1);

namespace App\Environments\Domain\Environment;

/**
 * Environments, Domain: the causes Barney knows for a step that stopped, or that would stop
 * (docs/decisions/2026-12-01-saying-why.md). Each has its remedy on the project's page.
 */
enum ProblemKind: string
{
	/** The Compose file could not be read: what it says about services and files is unknown. */
	case ComposeUnread = 'compose-unread';
	/** A file the project needs is not in the clone. Subject: its path. */
	case MissingFile = 'missing-file';
	/** A program a command calls is not in the image. Subject: the program. */
	case MissingProgram = 'missing-program';
	/** The command wanted to be root (sudo, apt-get). Subject: the packages it asked for, if any. */
	case NeedsRoot = 'needs-root';
	/** The repository's server refused the deploy key. */
	case KeyRefused = 'key-refused';
	/** The repository's server answered with another key than the one trusted. */
	case HostKeyChanged = 'host-key-changed';
	/** An image could not be pulled without a login. Subject: the image or its registry. */
	case RegistryLogin = 'registry-login';
	/** A package registry refused the request. Subject: the file that holds its token. */
	case PackageLogin = 'package-login';
	/** A variable the Compose file needs has no value. Subject: its name. */
	case MissingVariable = 'missing-variable';
	/** A kernel setting of the work host is too low. Subject: the setting. */
	case HostSetting = 'host-setting';
	/** The container ran out of memory. */
	case OutOfMemory = 'out-of-memory';
	/** The work host's disk is full. */
	case OutOfDisk = 'out-of-disk';
	/** Docker Hub's pull limit was reached. */
	case PullLimit = 'pull-limit';
	/** The project's own Docker does not answer. */
	case DockerDown = 'docker-down';
	/** It did not end within its time limit. */
	case TimedOut = 'timed-out';
	/** The owner stopped it. */
	case Stopped = 'stopped';
	/** The worker doing it went away. */
	case WorkerGone = 'worker-gone';
	/** None of the causes above. */
	case Unknown = 'unknown';
}
