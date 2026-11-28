<?php

declare(strict_types=1);

namespace App\Projects\Presentation\Twig;

use App\Projects\Application\Query\ProjectView;
use App\Projects\Presentation\Http\ProjectLogoController;
use App\Shared\Application\Bus\QueryBus;
use App\Storage\Application\Query\StorageStatusQuery;
use App\Storage\Application\Query\StorageStatusView;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * Projects, Presentation: the logo of a project on its settings page
 * (`<twig:Projects:LogoField :project="..." />`): the logo or its initial, a picture to upload,
 * and removing it. Without a bucket, greyed out, saying a bucket is needed and where to connect it.
 * Template: templates/components/Projects/LogoField.html.twig.
 */
#[AsTwigComponent('Projects:LogoField', template: 'components/Projects/LogoField.html.twig')]
final class LogoField
{
	public const string CSRF_ID = ProjectLogoController::CSRF_ID;

	public ProjectView $project;

	public function __construct(private readonly QueryBus $queries)
	{
	}

	public function storageConnected(): bool
	{
		return $this->queries->ask(new StorageStatusQuery(), StorageStatusView::class)->connected;
	}
}
