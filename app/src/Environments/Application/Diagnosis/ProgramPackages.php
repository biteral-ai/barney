<?php

declare(strict_types=1);

namespace App\Environments\Application\Diagnosis;

/**
 * Environments, Application: the Debian packages (trixie, the project image's) that bring a
 * program, for the programs projects' commands call most. A program not here has no package
 * Barney knows: the owner names it, or installs it in the setup itself.
 */
final class ProgramPackages
{
	private const array PACKAGES = [
		'node' => ['nodejs'], 'nodejs' => ['nodejs'], 'npm' => ['nodejs', 'npm'], 'npx' => ['nodejs', 'npm'],
		'corepack' => ['nodejs', 'node-corepack'], 'yarn' => ['nodejs', 'node-corepack'], 'pnpm' => ['nodejs', 'node-corepack'],
		'php' => ['php-cli'], 'composer' => ['composer', 'php-cli', 'unzip'],
		'python' => ['python3', 'python-is-python3'], 'python3' => ['python3', 'python3-venv'], 'pip' => ['python3-pip'], 'pip3' => ['python3-pip'],
		'pipenv' => ['pipenv'], 'poetry' => ['python3-poetry'], 'virtualenv' => ['python3-virtualenv'],
		'ruby' => ['ruby'], 'gem' => ['ruby'], 'bundle' => ['ruby-bundler'], 'bundler' => ['ruby-bundler'], 'rake' => ['rake'],
		'go' => ['golang-go'], 'cargo' => ['cargo'], 'rustc' => ['rustc'],
		'java' => ['default-jre-headless'], 'javac' => ['default-jdk-headless'], 'mvn' => ['maven'], 'gradle' => ['gradle'],
		'mix' => ['elixir'], 'elixir' => ['elixir'],
		'gcc' => ['build-essential'], 'cc' => ['build-essential'], 'g++' => ['build-essential'], 'cmake' => ['cmake'], 'pkg-config' => ['pkg-config'],
		'mkcert' => ['mkcert'], 'jq' => ['jq'], 'yq' => ['yq'], 'wget' => ['wget'], 'unzip' => ['unzip'], 'zip' => ['zip'], 'rsync' => ['rsync'],
		'xz' => ['xz-utils'], 'bzip2' => ['bzip2'], 'gpg' => ['gnupg'], 'envsubst' => ['gettext-base'], 'openssl' => ['openssl'],
		'git-lfs' => ['git-lfs'], 'psql' => ['postgresql-client'], 'pg_dump' => ['postgresql-client'], 'mysql' => ['mariadb-client'], 'mariadb' => ['mariadb-client'],
		'redis-cli' => ['redis-tools'], 'sqlite3' => ['sqlite3'], 'htpasswd' => ['apache2-utils'], 'dig' => ['dnsutils'], 'nc' => ['netcat-openbsd'],
		'ping' => ['iputils-ping'], 'ffmpeg' => ['ffmpeg'], 'convert' => ['imagemagick'], 'magick' => ['imagemagick'], 'aws' => ['awscli'],
		'vim' => ['vim-tiny'], 'nano' => ['nano'], 'file' => ['file'], 'bc' => ['bc'], 'tree' => ['tree'], 'lsof' => ['lsof'],
	];

	/**
	 * @return list<string> none when Barney knows no package for it
	 */
	public static function for(string $program): array
	{
		return self::PACKAGES[$program] ?? [];
	}
}
