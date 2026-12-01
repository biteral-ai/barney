<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

/**
 * Environments, Infrastructure: the recipe of a project's image: Barney's base plus the project's
 * extra Debian packages. Built on the work host from this text alone (no files are sent).
 *
 * The base holds what any project's own tooling is expected to find: Docker with Compose (also
 * under its old name `docker-compose`), git, the task runners make, just and Task (a release of
 * Task pinned by its checksum: Debian has none), an SSH client, and an unprivileged `agent` user
 * allowed to use the inner Docker. The AI program comes as lines given by the Providers
 * context.
 */
final class ProjectImage
{
	/**
	 * The release of Task (taskfile.dev) every image holds, and the SHA-256 of its archive for each
	 * architecture, as GitHub publishes them.
	 */
	public const string TASK_VERSION = '3.54.0';

	private const array TASK_SHA256 = [
		'amd64' => '680859dbb4d881a9c72d4d9a8f510825450849af8567deacd7302c01124416fb',
		'arm64' => 'd7189d439d4a6058e39e1b2acd7c8b27acd4856691b408f23b242e4294e1df5b',
	];

	/**
	 * @param list<string> $packages      already checked to be Debian package names
	 * @param string       $providerImage Dockerfile lines from the Providers context
	 */
	public static function dockerfile(array $packages, string $providerImage = ''): string
	{
		$task = self::TASK_VERSION;
		$amd64 = self::TASK_SHA256['amd64'];
		$arm64 = self::TASK_SHA256['arm64'];
		$extra = [] === $packages ? '' : 'RUN apt-get update && apt-get install -y --no-install-recommends '.implode(' ', $packages)." && rm -rf /var/lib/apt/lists/*\n";

		return <<<DOCKERFILE
			# Barney project environment (App\\Environments\\Infrastructure\\Docker\\ProjectImage).
			FROM debian:trixie-slim
			RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl git make just openssh-client procps iproute2 less \\
			 && install -m 0755 -d /etc/apt/keyrings \\
			 && curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc \\
			 && echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian trixie stable" > /etc/apt/sources.list.d/docker.list \\
			 && apt-get update && apt-get install -y --no-install-recommends docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin \\
			 && rm -rf /var/lib/apt/lists/*
			RUN arch=\$(dpkg --print-architecture) \\
			 && case "\$arch" in amd64) sum={$amd64} ;; arm64) sum={$arm64} ;; *) echo "No Task release for \$arch" >&2; exit 1 ;; esac \\
			 && curl -fsSL -o /tmp/task.tar.gz "https://github.com/go-task/task/releases/download/v{$task}/task_linux_\$arch.tar.gz" \\
			 && echo "\$sum  /tmp/task.tar.gz" | sha256sum -c - \\
			 && tar -xzf /tmp/task.tar.gz -C /usr/local/bin task && rm /tmp/task.tar.gz
			RUN printf '#!/bin/sh\\nexec docker compose "\$@"\\n' > /usr/local/bin/docker-compose && chmod 755 /usr/local/bin/docker-compose
			RUN useradd --create-home --shell /bin/bash agent && usermod -aG docker agent
			RUN printf '#!/bin/sh\\nchown agent:agent /work /home/agent\\nexec dockerd\\n' > /usr/local/bin/barney-environment && chmod 755 /usr/local/bin/barney-environment
			{$extra}{$providerImage}WORKDIR /work
			ENTRYPOINT ["/usr/local/bin/barney-environment"]

			DOCKERFILE;
	}
}
