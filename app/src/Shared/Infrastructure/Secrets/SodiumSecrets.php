<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Secrets;

use App\Shared\Application\Port\Secrets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Shared kernel, Infrastructure: Secrets with libsodium.
 *
 * The key is BARNEY_SECRETS_KEY, 32 random bytes in base64, set in the environment of each
 * installation (never committed). Encryption is XSalsa20-Poly1305 (secretbox) with a fresh nonce
 * stored in front of the ciphertext; fingerprints are keyed BLAKE2b. The two uses get different
 * keys derived from the one in the environment, so a fingerprint can never be used to decrypt.
 */
final readonly class SodiumSecrets implements Secrets
{
	private string $encryptionKey;

	private string $fingerprintKey;

	public function __construct(
		#[Autowire(env: 'BARNEY_SECRETS_KEY')]
		#[\SensitiveParameter]
		string $key,
	) {
		$master = base64_decode($key, true);
		if (false === $master || \SODIUM_CRYPTO_KDF_KEYBYTES !== strlen($master)) {
			throw new \RuntimeException('BARNEY_SECRETS_KEY must be 32 random bytes in base64. Generate one with: php -r "echo base64_encode(random_bytes(32));"');
		}
		// The derivation labels are part of how every stored secret was made: changing either one
		// makes every secret already stored unreadable. They kept the app's first name when it was
		// renamed Barney, and must never change.
		$this->encryptionKey = sodium_crypto_kdf_derive_from_key(\SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 1, 'lennyenc', $master);
		$this->fingerprintKey = sodium_crypto_kdf_derive_from_key(\SODIUM_CRYPTO_GENERICHASH_KEYBYTES, 2, 'lennyfpr', $master);
	}

	public function encrypt(#[\SensitiveParameter] string $plain): string
	{
		$nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

		return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->encryptionKey));
	}

	public function decrypt(string $encrypted): string
	{
		$raw = base64_decode($encrypted, true);
		if (false === $raw || strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
			throw new \RuntimeException('This secret cannot be read: it is not in the stored form.');
		}
		$plain = sodium_crypto_secretbox_open(
			substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
			$this->encryptionKey,
		);
		if (false === $plain) {
			throw new \RuntimeException('This secret cannot be read: it was stored with another key, or altered.');
		}

		return $plain;
	}

	public function fingerprint(#[\SensitiveParameter] string $plain): string
	{
		return sodium_bin2hex(sodium_crypto_generichash($plain, $this->fingerprintKey));
	}
}
