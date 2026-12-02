<?php

declare(strict_types=1);

namespace App\Environments\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Environments\Application\Command\ChooseCommandsCommand;
use App\Environments\Application\Command\ChooseServicesCommand;
use App\Environments\Application\Command\ForgetPrivateFileCommand;
use App\Environments\Application\Command\KeepPrivateFileCommand;
use App\Environments\Application\Command\SwitchProviderCommand;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Environments, Presentation: what the owner chooses for a project's environment, from its page:
 * the commands Barney sets it up, starts and stops it with (ChooseCommandsCommand), its private
 * files (KeepPrivateFileCommand, ForgetPrivateFileCommand;
 * docs/decisions/2026-12-01-private-files.md), the services reached from outside
 * (ChooseServicesCommand) and its AI provider (SwitchProviderCommand).
 *
 * A project's private files are secrets, and what can show or replace them asks who the person is
 * first (Access:Confirm in the form, ConfirmIdentityCommand here before anything else): replacing
 * one, removing one, and changing the commands of a project that keeps some, since a command can
 * print them.
 */
final readonly class ProjectSettingsController
{
	public function __construct(
		private CommandBus $commands,
		private FormGuard $guard,
		private Security $security,
		private TranslatorInterface $translator,
		private ProjectPage $page,
	) {
	}

	#[Route('/settings/projects/{key}/commands', name: 'settings_project_commands', methods: ['POST'])]
	public function commands(Request $request, string $key): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			if ([] !== $this->kept($key)) {
				$this->confirm($request);
			}
			$text = static fn (string $field): ?string => '' === trim($request->request->getString($field)) ? null : trim($request->request->getString($field));
			$this->commands->dispatch(new ChooseCommandsCommand($key, $request->request->getString('from'), $text('setup'), $text('start'), $text('stop')));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage());
		}

		return $this->page->back($key);
	}

	/**
	 * Keeps a private file. One Barney keeps already is replaced only from its own row (`replace`),
	 * which asks who the person is; the contents never come back in the page.
	 */
	#[Route('/settings/projects/{key}/files', name: 'settings_project_files', methods: ['POST'])]
	public function keepFile(Request $request, string $key): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$path = trim($request->request->getString('path'));
			if (\in_array($path, $this->kept($key), true)) {
				if (!$request->request->getBoolean('replace')) {
					throw new \InvalidArgumentException($this->translator->trans('settings.projects.files.kept_already', ['path' => $path]));
				}
				$this->confirm($request);
			}
			// A text area sends its lines ended as a browser does (CRLF); the file has them as typed.
			$this->commands->dispatch(new KeepPrivateFileCommand($key, $path, str_replace("\r\n", "\n", $request->request->getString('privateFile'))));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage(), ProjectPage::TAB_FILES);
		}

		return $this->page->back($key, $this->filesTab($key), 'private-files');
	}

	/**
	 * Stops keeping a private file (`path` in the address), once the person confirmed who they are.
	 */
	#[Route('/settings/projects/{key}/files/remove', name: 'settings_project_file_remove', methods: ['POST'])]
	public function forgetFile(Request $request, string $key): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$this->confirm($request);
			$this->commands->dispatch(new ForgetPrivateFileCommand($key, $request->query->getString('path')));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage(), ProjectPage::TAB_FILES);
		}

		return $this->page->back($key, $this->filesTab($key), 'private-files');
	}

	/**
	 * The services tab's form: each service's switch, names and HTTPS, one to add (its row filled),
	 * one added before to take away (its button), and whether to apply it now (Save and rebuild).
	 */
	#[Route('/settings/projects/{key}/services', name: 'settings_project_services', methods: ['POST'])]
	public function services(Request $request, string $key): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$choices = [];
			foreach ($request->request->all('services') as $row) {
				if (\is_array($row) && \is_string($row['key'] ?? null)) {
					$choices[$row['key']] = ['exposed' => '1' === ($row['exposed'] ?? null), 'names' => self::split(self::posted($row, 'names')), 'secure' => '1' === ($row['secure'] ?? null)];
				}
			}
			$new = $request->request->all('new');
			$name = trim(self::posted($new, 'name'));
			$added = null;
			if ('' !== $name) {
				$port = trim(self::posted($new, 'port'));
				if (1 !== preg_match('/^[0-9]{1,5}$/D', $port)) {
					throw new \InvalidArgumentException($this->translator->trans('settings.projects.services.port_number'));
				}
				$added = ['name' => strtolower($name), 'port' => (int) $port, 'names' => self::split(self::posted($new, 'names')), 'secure' => '1' === ($new['secure'] ?? null)];
			}
			$do = $request->request->getString('do');
			$this->commands->dispatch(new ChooseServicesCommand($key, $choices, $added, str_starts_with($do, 'remove:') ? [substr($do, 7)] : [], 'save' === $do));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage(), ProjectPage::TAB_SERVICES);
		}

		return $this->page->back($key, ProjectPage::TAB_SERVICES);
	}

	#[Route('/settings/projects/{key}/provider', name: 'settings_project_provider', methods: ['POST'])]
	public function provider(Request $request, string $key): Response
	{
		$this->guard->check($request, ProjectPage::CSRF_ID);
		$project = $this->page->project($key);
		try {
			$provider = trim($request->request->getString('provider'));
			if ('' === $provider) {
				throw new \InvalidArgumentException($this->translator->trans('settings.projects.needs_provider'));
			}
			$this->commands->dispatch(new SwitchProviderCommand($key, $provider));
		} catch (DomainException|\InvalidArgumentException $refused) {
			return $this->page->show($request, $project, $refused->getMessage(), ProjectPage::TAB_PROVIDER);
		}

		return $this->page->back($key, ProjectPage::TAB_PROVIDER);
	}

	/**
	 * The paths of the private files Barney keeps for the project.
	 *
	 * @return list<string>
	 */
	private function kept(string $key): array
	{
		$environment = $this->page->environment($key);

		return null === $environment ? [] : array_values(array_map(static fn (array $file): string => $file['path'], array_filter($environment->files, static fn (array $file): bool => null !== $file['savedAt'])));
	}

	/**
	 * The tab the private files are on: their own once the project is ready, the wizard's list before.
	 */
	private function filesTab(string $key): ?string
	{
		return 'ready' === $this->page->environment($key)?->stage ? ProjectPage::TAB_FILES : null;
	}

	/**
	 * @throws DomainException when the person did not confirm who they are
	 */
	private function confirm(Request $request): void
	{
		$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
	}

	/**
	 * One text field of a group the form posted (`services[0][names]`), empty when absent.
	 *
	 * @param array<mixed> $group
	 */
	private static function posted(array $group, string $field): string
	{
		return \is_string($group[$field] ?? null) ? $group[$field] : '';
	}

	/**
	 * @return list<string>
	 */
	private static function split(string $words): array
	{
		$split = preg_split('/[\s,]+/', $words);

		return array_values(array_filter(false === $split ? [] : $split, static fn (string $word): bool => '' !== $word));
	}
}
