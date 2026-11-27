<?php

declare(strict_types=1);

namespace App\Access\Application\Port;

/**
 * Access, Application port: the authenticator app's side of the second factor (time-based
 * one-time codes), as far as setting it up goes. Checking the code at sign-in is the security
 * layer's own work.
 */
interface Authenticator
{
	/**
	 * A new secret for a person to add to their authenticator app.
	 */
	public function newSecret(): string;

	/**
	 * Whether the code is the one the app shows now for this secret.
	 */
	public function matches(#[\SensitiveParameter] string $secret, string $code): bool;

	/**
	 * The address an authenticator app reads (as a QR code) to add the secret.
	 */
	public function enrolmentUri(#[\SensitiveParameter] string $secret, string $accountName): string;
}
