<?php

declare(strict_types=1);

/*
 * Hands PHPStan's Doctrine extension the entity manager, so it can check queries and mappings.
 */
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/../.env');

$kernel = new Kernel('test', true);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
