<?php

declare(strict_types=1);

namespace App\Access\Infrastructure\Security;

use App\Access\Application\Port\UsedCodes;
use Psr\Cache\CacheItemPoolInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvent;
use Scheb\TwoFactorBundle\Security\TwoFactor\Event\TwoFactorAuthenticationEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Access, Infrastructure: UsedCodes in the application's cache pool (kept under var/state, so it
 * outlives a cache clear), each code kept for as long as an authenticator's code is accepted
 * (KEPT_SECONDS: its thirty seconds and the leeway on both sides). Looking and marking happen
 * under a lock per person, so the same code sent twice at once is spent once.
 *
 * The code typed at the second step of signing in is spent here too (the security layer checks
 * it; this hears that it succeeded), so one record holds every use.
 */
final readonly class CacheUsedCodes implements UsedCodes, EventSubscriberInterface
{
	public const int KEPT_SECONDS = 90;

	public function __construct(
		#[Autowire(service: 'cache.app')]
		private CacheItemPoolInterface $cache,
		private LockFactory $locks,
	) {
	}

	public static function getSubscribedEvents(): array
	{
		return [TwoFactorAuthenticationEvents::SUCCESS => 'onSignedIn'];
	}

	public function spend(string $email, #[\SensitiveParameter] string $code): bool
	{
		$person = hash('sha256', mb_strtolower(trim($email)));
		$lock = $this->locks->createLock('used-code-'.$person, 10);
		$lock->acquire(true);
		try {
			$item = $this->cache->getItem('used_code.'.hash('sha256', $person.'|'.preg_replace('/\s+/', '', $code)));
			if ($item->isHit()) {
				return false;
			}
			$item->set(true);
			$item->expiresAfter(self::KEPT_SECONDS);
			$this->cache->save($item);

			return true;
		} finally {
			$lock->release();
		}
	}

	public function onSignedIn(TwoFactorAuthenticationEvent $event): void
	{
		$code = $event->getRequest()->request->get('_auth_code');
		if (\is_string($code) && '' !== trim($code)) {
			$this->spend($event->getToken()->getUserIdentifier(), $code);
		}
	}
}
