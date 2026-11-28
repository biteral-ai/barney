<?php

declare(strict_types=1);

namespace App\Storage\Presentation\Http;

use App\Shared\Application\Bus\QueryBus;
use App\Shared\Domain\Exception\DomainException;
use App\Shared\Domain\Exception\NotFound;
use App\Storage\Application\Query\FileQuery;
use App\Storage\Application\Query\FileView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Storage, Presentation: the pictures kept in the bucket (project logos, profile images), served
 * through Barney to people signed in, so the bucket stays private. Only those two folders, only
 * names Barney gives (a new picture is a new name, so they are cached for good), always as the
 * WebP Barney wrote. Backups are never served.
 */
final readonly class FilesController
{
	public function __construct(private QueryBus $queries)
	{
	}

	#[Route('/files/{folder}/{name}', name: 'storage_file', requirements: ['folder' => 'project-logos|profile-images', 'name' => '[A-Za-z0-9-]+\\.webp'], methods: ['GET'])]
	public function __invoke(string $folder, string $name): Response
	{
		try {
			$file = $this->queries->ask(new FileQuery($folder, $name), FileView::class);
		} catch (NotFound|DomainException) {
			throw new NotFoundHttpException('No such picture.');
		}
		$response = new Response($file->body, Response::HTTP_OK, [
			'Content-Type' => 'image/webp',
			'Cache-Control' => 'private, max-age=31536000, immutable',
			'X-Content-Type-Options' => 'nosniff',
			'Content-Security-Policy' => "default-src 'none'",
		]);

		return $response;
	}
}
