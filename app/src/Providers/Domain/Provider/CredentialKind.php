<?php

declare(strict_types=1);

namespace App\Providers\Domain\Provider;

/**
 * Providers, Domain: how a provider is paid for. A subscription token draws from the owner's
 * plan and its weekly limits; an API key is billed per token.
 */
enum CredentialKind: string
{
	case SubscriptionToken = 'subscription-token';
	case ApiKey = 'api-key';
}
