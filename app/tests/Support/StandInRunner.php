<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Environments\Application\Query\EnvironmentTarget;
use App\Providers\Application\Query\PreparedTurn;
use App\Runs\Application\Port\JournalRead;
use App\Runs\Application\Port\TurnFiles;
use App\Runs\Application\Port\TurnRunner;

/**
 * A container that records what a turn would get and answers like Claude Code.
 */
final class StandInRunner implements TurnRunner
{
	public ?TurnFiles $files = null;

	public ?PreparedTurn $turn = null;

	public string $answer = '{"type":"rate_limit_event","rate_limit_info":{"unifiedWindows":{"seven_day":{"utilization":0.68,"resetsAt":1795903200}}}}'."\n".'{"type":"assistant","message":{"content":[{"type":"tool_use","name":"Read","input":{"file_path":"README.md"}}]}}'."\n".'{"type":"result","is_error":false,"result":"Because.","session_id":"9c8b7a6f-5e4d-4c3b-a2a1-0f9e8d7c6b5a","modelUsage":{"claude-opus-5-5":{"inputTokens":10,"outputTokens":20,"cacheReadInputTokens":30,"cacheCreationInputTokens":40}}}'."\n";

	/** What the naming of a job answers (runs whose id starts with `title-`). */
	public string $titleAnswer = '{"type":"result","is_error":false,"result":"Feed fails without a city","session_id":"2b7c4d1e-9a8f-4e6d-b5c3-a1f0e9d8c7b6","modelUsage":{"claude-haiku-4-5":{"inputTokens":5,"outputTokens":3,"cacheReadInputTokens":0,"cacheCreationInputTokens":0}}}'."\n";

	/** @var array<string, PreparedTurn> every run started, by its id */
	public array $started = [];

	/** @var list<string> */
	public array $cleaned = [];

	public function folder(string $turnId): string
	{
		return '/barney/turns/'.$turnId;
	}

	public function start(EnvironmentTarget $target, string $turnId, TurnFiles $files, PreparedTurn $turn): void
	{
		$this->started[$turnId] = $turn;
		if (str_starts_with($turnId, 'title-')) {
			return;
		}
		$this->files = $files;
		$this->turn = $turn;
	}

	/** @var list<string> */
	public array $stopped = [];

	public function read(EnvironmentTarget $target, string $turnId, int $from, int $maxBytes): JournalRead
	{
		return new JournalRead(substr(str_starts_with($turnId, 'title-') ? $this->titleAnswer : $this->answer, $from, $maxBytes), 0);
	}

	public function errors(EnvironmentTarget $target, string $turnId): string
	{
		return '';
	}

	public function stop(EnvironmentTarget $target, string $turnId): void
	{
		$this->stopped[] = $turnId;
	}

	public function clean(EnvironmentTarget $target, string $turnId): void
	{
		$this->cleaned[] = $turnId;
	}
}
