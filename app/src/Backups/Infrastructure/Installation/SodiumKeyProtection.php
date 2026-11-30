<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Installation;

use App\Backups\Application\Port\KeyProtection;
use App\Backups\Application\Port\WrongPassphrase;

/**
 * Backups, Infrastructure: KeyProtection with libsodium. The passphrase becomes a key with Argon2id
 * (a fresh salt each time, at the "moderate" cost), which encrypts the installation's key with
 * XSalsa20-Poly1305. The result is JSON holding all it takes to open it again, but the passphrase.
 */
final readonly class SodiumKeyProtection implements KeyProtection
{
	public function protect(#[\SensitiveParameter] string $key, #[\SensitiveParameter] string $passphrase): string
	{
		$salt = random_bytes(\SODIUM_CRYPTO_PWHASH_SALTBYTES);
		$ops = \SODIUM_CRYPTO_PWHASH_OPSLIMIT_MODERATE;
		$memory = \SODIUM_CRYPTO_PWHASH_MEMLIMIT_MODERATE;
		$wrapping = sodium_crypto_pwhash(\SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $passphrase, $salt, $ops, $memory, \SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
		$nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$box = sodium_crypto_secretbox($key, $nonce, $wrapping);
		sodium_memzero($wrapping);

		return (string) json_encode([
			'kdf' => 'argon2id13',
			'ops' => $ops,
			'memory' => $memory,
			'salt' => base64_encode($salt),
			'nonce' => base64_encode($nonce),
			'box' => base64_encode($box),
		], \JSON_PRETTY_PRINT);
	}

	public function unprotect(string $protected, #[\SensitiveParameter] string $passphrase): string
	{
		$data = json_decode($protected, true);
		if (!\is_array($data) || 'argon2id13' !== ($data['kdf'] ?? null) || !\is_int($data['ops'] ?? null) || !\is_int($data['memory'] ?? null)) {
			throw new \RuntimeException('The backup\'s key is not in a form this Barney reads.');
		}
		// The file sets how hard the passphrase is to turn into a key: within the bounds libsodium
		// calls sensible, so a tampered file cannot make a restore take all memory or time.
		if ($data['ops'] < \SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE || $data['ops'] > \SODIUM_CRYPTO_PWHASH_OPSLIMIT_SENSITIVE
			|| $data['memory'] < \SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE || $data['memory'] > \SODIUM_CRYPTO_PWHASH_MEMLIMIT_SENSITIVE) {
			throw new \RuntimeException('The backup\'s key asks for settings this Barney does not use.');
		}
		$salt = self::bytes($data['salt'] ?? null);
		$nonce = self::bytes($data['nonce'] ?? null);
		$box = self::bytes($data['box'] ?? null);
		if (false === $salt || false === $nonce || false === $box || \SODIUM_CRYPTO_PWHASH_SALTBYTES !== \strlen($salt) || \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES !== \strlen($nonce)) {
			throw new \RuntimeException('The backup\'s key is damaged.');
		}
		$wrapping = sodium_crypto_pwhash(\SODIUM_CRYPTO_SECRETBOX_KEYBYTES, $passphrase, $salt, $data['ops'], $data['memory'], \SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
		$key = sodium_crypto_secretbox_open($box, $nonce, $wrapping);
		sodium_memzero($wrapping);
		if (false === $key) {
			throw WrongPassphrase::create();
		}

		return $key;
	}

	private static function bytes(mixed $base64): string|false
	{
		return \is_string($base64) ? base64_decode($base64, true) : false;
	}
}
