<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application: the provider refused the credential (wrong, expired, revoked, or not
 * allowed to do what Barney needs). The message says which, without the credential.
 */
final class CredentialRefusedByProvider extends \RuntimeException
{
}
