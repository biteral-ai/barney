<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Storage: the service that holds the bucket (StorageService). A connection already made is given
 * the service its address belongs to: none is Amazon S3, R2's and Backblaze's are recognised by
 * their host, anything else is another S3-compatible service.
 */
final class Version20261128170000 extends AbstractMigration
{
	public function getDescription(): string
	{
		return 'The service that holds the storage bucket';
	}

	public function up(Schema $schema): void
	{
		$this->addSql('CREATE TEMPORARY TABLE __temp__storage_connection AS SELECT endpoint, region, bucket, access_key_id, encrypted_secret, path_style, prefix, checked_at, id FROM storage_connection');
		$this->addSql('DROP TABLE storage_connection');
		$this->addSql('CREATE TABLE storage_connection (service VARCHAR(20) NOT NULL, endpoint VARCHAR(300) DEFAULT NULL, region VARCHAR(40) NOT NULL, bucket VARCHAR(63) NOT NULL, access_key_id VARCHAR(200) NOT NULL, encrypted_secret CLOB NOT NULL, path_style BOOLEAN NOT NULL, prefix VARCHAR(200) NOT NULL, checked_at DATETIME NOT NULL, id VARCHAR(20) NOT NULL, PRIMARY KEY (id))');
		$this->addSql("INSERT INTO storage_connection (service, endpoint, region, bucket, access_key_id, encrypted_secret, path_style, prefix, checked_at, id) SELECT CASE WHEN endpoint IS NULL THEN 'amazon-s3' WHEN endpoint LIKE 'https://%.r2.cloudflarestorage.com' THEN 'cloudflare-r2' WHEN endpoint LIKE 'https://s3.%.backblazeb2.com' THEN 'backblaze-b2' ELSE 'other' END, endpoint, region, bucket, access_key_id, encrypted_secret, path_style, prefix, checked_at, id FROM __temp__storage_connection");
		$this->addSql('DROP TABLE __temp__storage_connection');
	}

	public function down(Schema $schema): void
	{
		$this->addSql('ALTER TABLE storage_connection DROP COLUMN service');
	}
}
