<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\Identifier\Uuid;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Type;

/**
 * Shared kernel, Infrastructure: stores a typed id as its 36-character text.
 *
 * Each context declares one subclass per id (registered in config/packages/doctrine.yaml), so a
 * column hydrates straight into `ItemId` or `ProjectId`, never into a bare string.
 */
abstract class UuidType extends Type
{
	/**
	 * @return class-string<Uuid>
	 */
	abstract protected function idClass(): string;

	public function getSQLDeclaration(array $column, AbstractPlatform $platform): string
	{
		return $platform->getStringTypeDeclarationSQL(['length' => 36, 'fixed' => true]);
	}

	public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Uuid
	{
		if (null === $value || $value instanceof Uuid) {
			return $value;
		}
		if (!is_string($value)) {
			throw new \InvalidArgumentException('A '.$this->idClass().' column holds '.get_debug_type($value));
		}

		return ($this->idClass())::fromString($value);
	}

	public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
	{
		if (null === $value) {
			return null;
		}
		if ($value instanceof Uuid) {
			return $value->toString();
		}
		if (is_string($value)) {
			return ($this->idClass())::fromString($value)->toString();
		}
		throw new \InvalidArgumentException('Not a '.$this->idClass().': '.get_debug_type($value));
	}
}
