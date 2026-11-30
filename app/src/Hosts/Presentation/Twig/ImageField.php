<?php

declare(strict_types=1);

namespace App\Hosts\Presentation\Twig;

use App\Hosts\Application\Query\HostView;
use App\Hosts\Presentation\Http\HostImageController;
use App\Shared\Application\Bus\QueryBus;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Hosts, Presentation: the picture of a host on its settings page (`<twig:Hosts:ImageField
 * :host="..." />`), shown beside its name wherever it appears: the picture or its initial, a
 * picture to upload, and removing it. Without a bucket, greyed out, saying a bucket is needed and
 * where to connect it. Template: templates/components/Hosts/ImageField.html.twig.
 */
#[AsTwigComponent('Hosts:ImageField', template: 'components/Hosts/ImageField.html.twig')]
final class ImageField
{
	public const string CSRF_ID = HostImageController::CSRF_ID;

	public HostView $host;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function storageConnected(): bool
	{
		return $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected;
	}
}
