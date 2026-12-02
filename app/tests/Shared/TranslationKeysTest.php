<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Backups\Domain\Plan\Frequency;
use App\Environments\Application\Command\EnvironmentSteps;
use App\Environments\Domain\Environment\ProblemKind;
use App\Environments\Domain\Environment\ProjectSetup;
use App\Environments\Domain\Environment\RepositoryHosting;
use App\Instructions\Domain\Instruction\InstructionKind;
use App\Jobs\Domain\Job\Phase;
use App\Jobs\Domain\Job\Source;
use App\Jobs\Domain\Job\Turn;
use App\Providers\Application\Port\AgentPrograms;
use App\Providers\Domain\Provider\CredentialKind;
use App\Providers\Domain\Provider\ProviderKind;
use App\Storage\Domain\Connection\StorageService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Protects the words of every screen whose key is made from a value (a job's phase, a provider's
 * kind, an environment's step, the cause found for a step that stopped, a way a repository offers to set it up, a program's effort level): a new value without its text would show its raw key, and no
 * template check notices. Each value of each list has its text.
 */
final class TranslationKeysTest extends KernelTestCase
{
	public function testEveryValueShownOnAScreenHasItsText(): void
	{
		self::bootKernel();
		$translator = self::getContainer()->get('translator');
		\assert($translator instanceof TranslatorBagInterface);
		$catalogue = $translator->getCatalogue('en');
		$programs = self::getContainer()->get(AgentPrograms::class);

		$keys = [];
		foreach (Phase::cases() as $phase) {
			$keys[] = 'job.phase.'.$phase->value;
		}
		foreach (Source::cases() as $source) {
			$keys[] = 'job.source.'.$source->value;
		}
		foreach (Turn::cases() as $turn) {
			$keys[] = 'job.facts.turn.'.$turn->value;
		}
		foreach (Frequency::cases() as $frequency) {
			$keys[] = 'settings.backups.frequency.'.$frequency->value;
		}
		foreach (InstructionKind::cases() as $kind) {
			$keys[] = 'settings.instructions.kind.'.$kind->value;
		}
		foreach (StorageService::cases() as $service) {
			$keys[] = 'settings.storage.service.'.$service->value;
		}
		foreach (EnvironmentSteps::ALL as $step) {
			array_push($keys, 'settings.projects.running.'.$step, 'settings.projects.stage.busy.'.$step, 'settings.projects.stage.stopped.'.$step, 'settings.projects.step_name.'.$step);
		}
		foreach (ProblemKind::cases() as $kind) {
			$keys[] = 'settings.projects.problem.'.$kind->value;
		}
		foreach (['ok', 'missing', 'optional'] as $state) {
			$keys[] = 'need.state.'.$state;
		}
		foreach (ProjectSetup::KINDS as $kind) {
			$keys[] = 'settings.projects.dev.kind.'.$kind;
		}
		foreach (RepositoryHosting::cases() as $hosting) {
			$keys[] = 'settings.projects.hosting.'.$hosting->value;
			if (RepositoryHosting::OwnServer !== $hosting) {
				$keys[] = 'settings.projects.key.read_only.'.$hosting->value;
			}
		}
		foreach (CredentialKind::cases() as $credential) {
			$keys[] = 'settings.providers.credential.kind.'.$credential->value;
		}
		foreach (ProviderKind::cases() as $kind) {
			array_push($keys, 'settings.providers.kind.'.$kind->value, 'settings.providers.choice.'.$kind->value.'.title', 'settings.providers.choice.'.$kind->value.'.text', 'settings.providers.credential.lead.'.$kind->value);
			foreach ($programs->for($kind)->effortLevels() as $level) {
				array_push($keys, 'effort.level.'.$level, 'settings.providers.models.level.'.$level);
			}
			foreach ($programs->for($kind)->credentialKinds() as $credential) {
				array_push($keys, 'settings.providers.credential.field.'.$kind->value.'.'.$credential->value, 'settings.providers.credential.get.'.$kind->value.'.'.$credential->value);
			}
		}

		$missing = array_values(array_filter($keys, static fn (string $key): bool => !$catalogue->defines($key, 'messages+intl-icu') && !$catalogue->defines($key)));
		self::assertSame([], $missing, 'These have no text');
	}
}
