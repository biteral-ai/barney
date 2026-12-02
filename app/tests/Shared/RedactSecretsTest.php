<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Infrastructure\Logging\RedactSecretsProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

/**
 * Protects the logs from secrets: the value under any key that names one is hidden, as the fields
 * that carry secrets are called in Barney's forms, at any depth; a setup link's token is hidden in
 * text too; what only looks alike (a count of tokens, an exit code) is left to read.
 */
final class RedactSecretsTest extends TestCase
{
	public function testEveryFieldThatCarriesASecretIsHidden(): void
	{
		$secrets = ['_token', 'password', 'confirm_password', 'current_password', 'password_again', 'passphrase', 'passphrase_current', 'passphrase_again', 'confirm_code', '_auth_code', 'code', 'recovery_codes', 'credential', 'secret', 'setup_link', 'privateFile', 'private_file', '_csrf_token'];
		$record = new LogRecord(new \DateTimeImmutable(), 'app', Level::Info, 'Posted to /setup/0123abcd', ['form' => array_fill_keys($secrets, 'hunter2'), 'exit_code' => 2, 'input_tokens' => 12]);

		$redacted = (new RedactSecretsProcessor())($record);

		/** @var array<string, string> $form */
		$form = $redacted->context['form'];
		foreach ($secrets as $key) {
			self::assertSame('[hidden]', $form[$key], $key.' must never reach a log');
		}
		self::assertSame(2, $redacted->context['exit_code']);
		self::assertSame(12, $redacted->context['input_tokens']);
		self::assertSame('Posted to /setup/[hidden]', $redacted->message);
	}
}
