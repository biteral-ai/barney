<?php

declare(strict_types=1);

namespace App\Backups\Presentation\Http;

use App\Access\Application\Command\ConfirmIdentityCommand;
use App\Backups\Application\Command\PlanBackupsCommand;
use App\Backups\Application\Command\RunBackupWork;
use App\Backups\Application\Command\SetBackupPassphraseCommand;
use App\Backups\Application\Query\BackupsQuery;
use App\Backups\Application\Query\BackupsView;
use App\Backups\Application\RestoreBackup;
use App\Backups\Domain\BackupName;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Presentation\Http\FormGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Backups, Presentation: Settings, Backups. The passphrase backups are protected with, how often
 * they run and how many are kept, a backup now, and the backups in the bucket, each of which can
 * be restored from its own page: it says plainly what is lost, asks for the passphrase and for
 * RESTORE typed out. After a restore the person signs in again, against the restored database.
 */
final readonly class BackupsController
{
	public const string CSRF_ID = 'settings.backups';

	public function __construct(
		private QueryBus $queries,
		private CommandBus $commands,
		private RestoreBackup $restore,
		private WorkQueue $work,
		private FormGuard $guard,
		private UrlGeneratorInterface $urls,
		private Environment $twig,
		private Security $security,
	) {
	}

	#[Route('/settings/backups', name: 'settings_backups', methods: ['GET', 'POST'])]
	public function list(Request $request): Response
	{
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				match ($request->request->getString('action')) {
					'passphrase' => $this->changePassphrase($request),
					'plan' => $this->commands->dispatch(new PlanBackupsCommand(
						$request->request->getBoolean('enabled'),
						$request->request->getString('frequency'),
						'all' === $request->request->getString('retention') ? null : $request->request->getInt('keep'),
					)),
					'now' => $this->queueBackup($request),
					default => throw new \InvalidArgumentException('Nothing to do.'),
				};

				return new RedirectResponse($this->urls->generate('settings_backups'));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException|\ValueError $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page('settings/backups.html.twig', ['problem' => $problem]);
	}

	#[Route('/settings/backups/{name}/restore', name: 'settings_backup_restore', requirements: ['name' => '\\d{4}-\\d{2}-\\d{2}-\\d{6}'], methods: ['GET', 'POST'])]
	public function restore(Request $request, string $name): Response
	{
		try {
			$backup = BackupName::fromString($name);
		} catch (\InvalidArgumentException) {
			throw new NotFoundHttpException('No such backup.');
		}
		$problem = null;
		if ($request->isMethod('POST')) {
			$this->guard->check($request, self::CSRF_ID);
			try {
				$this->confirmed($request);
				$this->restore->restore($backup->value, $request->request->getString('passphrase'), $request->request->getString('confirmation'));
				$session = $request->getSession();
				$session->invalidate();
				if ($session instanceof FlashBagAwareSessionInterface) {
					$session->getFlashBag()->add('restored', $backup->value);
				}

				return new RedirectResponse($this->urls->generate('access_sign_in'));
			} catch (DomainException|\InvalidArgumentException|\RuntimeException $refused) {
				$problem = $refused->getMessage();
			}
		}

		return $this->page('settings/backup-restore.html.twig', ['problem' => $problem, 'backup' => $backup->value, 'moment' => $backup->moment()]);
	}

	/**
	 * The signed-in person confirms who they are before the passphrase changes or a backup is
	 * restored (ConfirmIdentityCommand).
	 */
	private function confirmed(Request $request): void
	{
		$this->commands->dispatch(new ConfirmIdentityCommand((string) $this->security->getUser()?->getUserIdentifier(), $request->request->getString('confirm_password'), $request->request->getString('confirm_code')));
	}

	private function changePassphrase(Request $request): void
	{
		$this->confirmed($request);
		$this->commands->dispatch(new SetBackupPassphraseCommand($request->request->getString('passphrase'), $request->request->getString('passphrase_again'), $request->request->getString('passphrase_current')));
	}

	/**
	 * A backup now, on the quick worker (RunBackupWork): its outcome shows with the last backups
	 * once it is done.
	 */
	private function queueBackup(Request $request): void
	{
		$this->work->queue(new RunBackupWork());
		$session = $request->getSession();
		if ($session instanceof FlashBagAwareSessionInterface) {
			$session->getFlashBag()->add('backup_queued', 'settings.backups.queued');
		}
	}

	/**
	 * @param array<string, mixed> $variables
	 */
	private function page(string $template, array $variables): Response
	{
		$response = new Response($this->twig->render($template, $variables + [
			'backups' => $this->queries->ask(new BackupsQuery(), BackupsView::class),
			'minimumPassphrase' => SetBackupPassphraseCommand::MIN_LENGTH,
			'confirmation' => RestoreBackup::CONFIRMATION,
		]));
		$response->headers->set('Cache-Control', 'no-store');

		return $response;
	}
}
