<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Providers\Application\Port\AgentProgram;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Providers\Infrastructure\ClaudeCode\ClaudeCodeProgram;
use App\Providers\Infrastructure\Opencode\OpencodeGoogleProgram;
use App\Shared\Application\Port\Secrets;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Test support: an AI provider with a stored credential, put straight into the repository, so no
 * release is looked up and no credential is checked with anyone (a project needs a provider); and
 * the real programs with what they ask the network answered by the test.
 */
trait Providers
{
	protected static function provider(string $key = 'claude', ProviderKind $kind = ProviderKind::ClaudeCode, ?string $version = null): Provider
	{
		$container = self::getContainer();
		$provider = Provider::add(ProviderId::generate(), $key, ucfirst($key), $kind, $version ?? (ProviderKind::ClaudeCode === $kind ? '2.1.289' : '1.19.6'), str_repeat('b', 64), new \DateTimeImmutable());
		$provider->setCredential(CredentialKind::ApiKey, $container->get(Secrets::class)->encrypt('a-credential-that-is-not-real-but-long-enough'));
		$container->get(ProviderRepository::class)->add($provider);

		return $provider;
	}

	/**
	 * The real programs, every request they make (a release, a models listing) answered by
	 * `$answer` instead of the network.
	 *
	 * @param \Closure(string, string): MockResponse $answer given the method and the address
	 */
	protected static function programsAnswering(\Closure $answer): void
	{
		$http = new MockHttpClient($answer);
		self::getContainer()->set(AgentPrograms::class, new class(new ClaudeCodeProgram($http), new OpencodeGoogleProgram($http)) implements AgentPrograms {
			public function __construct(
				private ClaudeCodeProgram $claude,
				private OpencodeGoogleProgram $gemini,
			) {
			}

			public function for(ProviderKind $kind): AgentProgram
			{
				return ProviderKind::ClaudeCode === $kind ? $this->claude : $this->gemini;
			}
		});
	}
}
