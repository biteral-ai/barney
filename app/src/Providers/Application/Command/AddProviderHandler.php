<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles AddProviderCommand. The provider pins the version of its program
 * Barney was last tested with and runs the program's default model; its key, which the console and
 * the environments use and which never changes, is made from its name (`claude`, then `claude-2`
 * for a second Claude account). The credential is stored with it, in the same transaction, so a
 * provider is never left without one; a credential the program cannot take is refused before
 * anything is added.
 */
#[AsCommandHandler]
final readonly class AddProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private SetProviderCredentialHandler $credentials,
		private Clock $clock,
	) {
	}

	/**
	 * @throws \InvalidArgumentException
	 * @throws \RuntimeException         when the program's release cannot be found
	 */
	public function __invoke(AddProviderCommand $command): string
	{
		$kind = ProviderKind::tryFrom($command->kind) ?? throw new \InvalidArgumentException('Unknown kind of provider "'.$command->kind.'".');
		$program = $this->programs->for($kind);
		$version = $program->testedVersion();
		$key = $this->freeKey(self::keyFrom($command->name));
		$provider = Provider::add(ProviderId::generate(), $key, $command->name, $kind, $version, $program->releaseChecksum($version), null, $this->clock->now());
		$this->credentials->store($provider, $command->credentialKind, $command->credential);
		$this->providers->add($provider);

		return $key;
	}

	/**
	 * A key from a name: lowercase ASCII words joined by dashes, starting with a letter; `provider`
	 * when the name gives none.
	 */
	public static function keyFrom(string $name): string
	{
		$ascii = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);
		$key = trim((string) preg_replace('/[^a-z0-9]+/', '-', false === $ascii ? '' : $ascii), '-');
		$key = (string) preg_replace('/^[^a-z]+/', '', $key);
		if ('' === $key) {
			$key = 'provider';
		}

		return rtrim(substr($key, 0, 32), '-');
	}

	/**
	 * The key itself when no provider has it, else the first of `<key>-2`, `<key>-3`... free.
	 */
	private function freeKey(string $key): string
	{
		$candidate = $key;
		for ($n = 2; null !== $this->providers->findByKey($candidate); ++$n) {
			$candidate = $key.'-'.$n;
		}

		return $candidate;
	}
}
