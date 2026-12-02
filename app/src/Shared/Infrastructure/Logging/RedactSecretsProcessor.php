<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Logging;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

/**
 * Shared kernel, Infrastructure: takes secrets out of every log record before it is written
 * (engineering rule 6): any value under a key that names a secret (a setup link's token, a password,
 * a credential, a passphrase, a code), and the token in a setup link's address, which the router
 * and the request listener log as they are.
 */
#[AsMonologProcessor]
final class RedactSecretsProcessor
{
	private const string HIDDEN = '[hidden]';

	/**
	 * Keys whose values are never logged, whatever their depth in the record: a secret's name
	 * (`password`, `_token`, `code`...), alone or as the fields that carry one are called
	 * (`confirm_code`, `_auth_code`, `current_password`, `passphrase_again`, `recovery_codes`).
	 * A form field holding a secret is named so that it matches.
	 */
	private const string SECRET_KEYS = '/^_?((confirm|current|new|auth|recovery|csrf)_?)?(token|password|passphrase|credential|secret|code|setup_?link|private_?file)s?(_?(again|current))?$/iD';

	public function __invoke(LogRecord $record): LogRecord
	{
		return $record->with(
			message: self::redactText($record->message),
			context: self::redact($record->context),
			extra: self::redact($record->extra),
		);
	}

	/**
	 * @param array<mixed> $values
	 *
	 * @return array<mixed>
	 */
	private static function redact(array $values): array
	{
		foreach ($values as $key => $value) {
			if (\is_string($key) && 1 === preg_match(self::SECRET_KEYS, $key)) {
				$values[$key] = self::HIDDEN;
			} elseif (\is_array($value)) {
				$values[$key] = self::redact($value);
			} elseif (\is_string($value)) {
				$values[$key] = self::redactText($value);
			}
		}

		return $values;
	}

	private static function redactText(string $text): string
	{
		return (string) preg_replace('#/setup/[A-Za-z0-9_-]+#', '/setup/'.self::HIDDEN, $text);
	}
}
