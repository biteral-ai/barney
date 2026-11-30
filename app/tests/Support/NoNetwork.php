<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Test support: the HTTP client of the test environment answers every request with this, which
 * fails the test, so no test ever reaches a real provider, release server or bucket. A test that
 * needs an answer gives the code under test a MockHttpClient of its own.
 */
final class NoNetwork
{
	public function __invoke(string $method, string $url): MockResponse
	{
		throw new \LogicException('A test reached the network: '.$method.' '.$url);
	}
}
