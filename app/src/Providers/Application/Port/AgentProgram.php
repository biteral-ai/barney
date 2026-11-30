<?php

declare(strict_types=1);

namespace App\Providers\Application\Port;

/**
 * Providers, Application port: one AI program Barney drives (Claude Code, opencode): installed
 * (ProgramRelease), paid for (ProgramCredentials), its account's models listed (ProgramCatalog),
 * run for a turn (TurnDriver) and read (TurnReader). Adding a provider is adding one
 * implementation; nothing else in Barney knows which program runs a turn.
 */
interface AgentProgram extends ProgramRelease, ProgramCredentials, ProgramCatalog, TurnDriver, TurnReader
{
}
