<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

/**
 * Environments, Infrastructure: the recipe of a project's image: Barney's base plus the project's
 * extra Debian packages. Built on the work host from this text alone (no files are sent).
 *
 * The base holds what any project's own tooling is expected to find: Docker with Compose (also
 * under its old name `docker-compose`), git, make, an SSH client, and an unprivileged `agent`
 * user allowed to use the inner Docker. The AI program comes as lines given by the Providers
 * context.
 */
final class ProjectImage
{
	/**
	 * @param list<string> $packages      already checked to be Debian package names
	 * @param string       $providerImage Dockerfile lines from the Providers context
	 */
	public static function dockerfile(array $packages, string $providerImage = ''): string
	{
		$extra = [] === $packages ? '' : 'RUN apt-get update && apt-get install -y --no-install-recommends '.implode(' ', $packages)." && rm -rf /var/lib/apt/lists/*\n";

		return <<<DOCKERFILE
			# Barney project environment (App\\Environments\\Infrastructure\\Docker\\ProjectImage).
			FROM debian:trixie-slim
			RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl git make openssh-client procps iproute2 less \\
			 && install -m 0755 -d /etc/apt/keyrings \\
			 && curl -fsSL https://download.docker.com/linux/debian/gpg -o /etc/apt/keyrings/docker.asc \\
			 && echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/debian trixie stable" > /etc/apt/sources.list.d/docker.list \\
			 && apt-get update && apt-get install -y --no-install-recommends docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin \\
			 && rm -rf /var/lib/apt/lists/*
			RUN printf '#!/bin/sh\\nexec docker compose "\$@"\\n' > /usr/local/bin/docker-compose && chmod 755 /usr/local/bin/docker-compose
			RUN useradd --create-home --shell /bin/bash agent && usermod -aG docker agent
			RUN printf '#!/bin/sh\\nchown agent:agent /work /home/agent\\nexec dockerd\\n' > /usr/local/bin/barney-environment && chmod 755 /usr/local/bin/barney-environment
			{$extra}{$providerImage}WORKDIR /work
			ENTRYPOINT ["/usr/local/bin/barney-environment"]

			DOCKERFILE;
	}
}
