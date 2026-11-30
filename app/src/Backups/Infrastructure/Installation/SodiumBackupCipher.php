<?php

declare(strict_types=1);

namespace App\Backups\Infrastructure\Installation;

use App\Backups\Application\Port\BackupCipher;
use App\Backups\Application\Port\BackupDamaged;

/**
 * Backups, Infrastructure: BackupCipher with libsodium's secret stream (XChaCha20-Poly1305), in
 * chunks of 64 KiB, the last one marked final so a stream cut short is refused. The key is derived
 * from the installation's key for this one purpose (never the key that encrypts stored secrets);
 * what the database belongs to is authenticated with its first chunk.
 */
final readonly class SodiumBackupCipher implements BackupCipher
{
	private const int CHUNK = 65536;
	private const string CONTEXT = 'barneybk';

	public function seal(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] string $installationKey, string $associated): string
	{
		[$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(self::key($installationKey));
		\assert(\is_string($state) && \is_string($header));
		$sealed = $header;
		$chunks = str_split($plain, self::CHUNK);
		$last = \count($chunks) - 1;
		foreach ($chunks as $index => $chunk) {
			$sealed .= sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, 0 === $index ? $associated : '', $index === $last ? \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
		}

		return $sealed;
	}

	public function open(string $sealed, #[\SensitiveParameter] string $installationKey, string $associated): string
	{
		$headerBytes = \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
		if (\strlen($sealed) < $headerBytes + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
			throw BackupDamaged::create();
		}
		$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($sealed, 0, $headerBytes), self::key($installationKey));
		$plain = '';
		$offset = $headerBytes;
		$first = true;
		$tag = null;
		while ($offset < \strlen($sealed)) {
			$chunk = substr($sealed, $offset, self::CHUNK + \SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
			$offset += \strlen($chunk);
			$opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk, $first ? $associated : '');
			if (false === $opened) {
				throw BackupDamaged::create();
			}
			[$part, $tag] = $opened;
			\assert(\is_string($part));
			$plain .= $part;
			$first = false;
			if (\SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL === $tag && $offset < \strlen($sealed)) {
				throw BackupDamaged::create();
			}
		}
		if (\SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL !== $tag) {
			throw BackupDamaged::create();
		}

		return $plain;
	}

	private static function key(#[\SensitiveParameter] string $installationKey): string
	{
		return sodium_crypto_kdf_derive_from_key(\SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, 1, self::CONTEXT, sodium_crypto_generichash($installationKey, '', \SODIUM_CRYPTO_KDF_KEYBYTES));
	}
}
