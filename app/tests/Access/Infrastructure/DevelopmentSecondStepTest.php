<?php

declare(strict_types=1);

namespace App\Tests\Access\Infrastructure;

use App\Access\Infrastructure\Security\DevelopmentSecondStep;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;

/**
 * Protects the second step outside development: it is skipped only when the application runs in
 * `dev` and the installation asked for it; in any other environment it is always asked.
 */
final class DevelopmentSecondStepTest extends TestCase
{
	public function testOnlyADevelopmentInstallationThatAskedSkipsIt(): void
	{
		$context = self::createStub(AuthenticationContextInterface::class);

		self::assertFalse(new DevelopmentSecondStep('dev', true)->shouldPerformTwoFactorAuthentication($context));
		self::assertTrue(new DevelopmentSecondStep('dev', false)->shouldPerformTwoFactorAuthentication($context));
		self::assertTrue(new DevelopmentSecondStep('dev', null)->shouldPerformTwoFactorAuthentication($context));
		self::assertTrue(new DevelopmentSecondStep('prod', true)->shouldPerformTwoFactorAuthentication($context));
		self::assertTrue(new DevelopmentSecondStep('test', true)->shouldPerformTwoFactorAuthentication($context));
	}
}
