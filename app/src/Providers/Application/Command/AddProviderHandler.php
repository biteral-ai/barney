<?php

declare(strict_types=1);

namespace App\Providers\Application\Command;

use App\Providers\Application\CredentialPolicy;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\Provider;
use App\Providers\Domain\Provider\ProviderId;
use App\Providers\Domain\Provider\ProviderKind;
use App\Providers\Domain\Provider\ProviderRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Identifier\KeyFromName;
use App\Shared\Domain\Time\Clock;

/**
 * Providers, Application: handles AddProviderCommand. The provider pins the version of its program
 * Barney was last tested with; its key, which the console and
 * the environments use and which never changes, is made from its name (Shared's KeyFromName:
 * `claude`, then `claude-2` for a second Claude account). The credential is stored with it, in the same transaction, so a
 * provider is never left without one; a credential the program cannot take is refused before
 * anything is added. Its check is queued at once (CheckCredentialCommand): the page it lands on
 * follows it.
 */
#[AsCommandHandler]
final readonly class AddProviderHandler
{
	public function __construct(
		private ProviderRepository $providers,
		private AgentPrograms $programs,
		private CredentialPolicy $credentials,
		private Clock $clock,
		private CommandBus $commands,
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
		$key = KeyFromName::make($command->name, 'provider', fn (string $key): bool => null !== $this->providers->findByKey($key));
		$provider = Provider::add(ProviderId::generate(), $key, $command->name, $kind, $version, $program->releaseChecksum($version), $this->clock->now());
		$this->credentials->store($provider, $command->credentialKind, $command->credential);
		$this->providers->add($provider);
		$this->commands->dispatch(new CheckCredentialCommand($key));

		return $key;
	}
}
