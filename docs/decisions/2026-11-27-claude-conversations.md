# How the runner talks to Claude

Experiment run on sarge on 2026-11-27, with Claude Code 2.1.289 signed in to the owner's claude.ai
account, on Haiku, with no tools unless stated. Each finding below was observed, not read in the
documentation.

## What works

- **A conversation continues across separate processes.** `claude -p --output-format json` returns a
  `session_id`; a later `claude -p "<next message>" --resume <session_id>` continues the same
  conversation (it remembered a word given in the first turn). The session id is all Lenny has to
  keep between turns.
- **One process can also carry several turns.** With `--input-format stream-json --output-format
  stream-json --verbose`, each user message written on stdin produces events and ends with one
  `result` event; the next message continues the conversation in the same process.
- **Every turn reports its tokens.** The `result` carries `usage` (input, output, cache creation,
  cache read, thinking tokens) and `modelUsage` per model, with the model's canonical name. Enough for
  the ledger, counted in tokens.
- **The weekly limit is readable.** In stream-json, a `rate_limit_event` arrives with
  `rate_limit_info.unifiedWindows.seven_day.utilization` (0.67 at the time) and `resetsAt` (a unix
  epoch: 2026-11-28 22:00 UTC). That is what the Inbox's weekly bar and its even-pace mark need. It
  comes with a turn, so the bar shows the value of the last turn run, never a live poll.
- **An approval reaches the host and the host's answer steers the agent.** With
  `--permission-prompt-tool stdio`, every tool use that needs permission arrives on stdout as a
  `control_request` (`subtype: can_use_tool`, the tool name and its input). The host answers with a
  `control_response`: `allow` (optionally with changed input), or `deny` with a message. A denial
  saying "name the file b.txt instead" made the agent write b.txt. Without that flag, the same request
  is denied silently and the turn ends asking for permission in prose.

## What it decides

- **A turn is one process.** Lenny's decisions can wait hours, so the runner never keeps a process
  open waiting for the owner. A turn runs until its `result`; when it ends with a question or a
  proposal, the item's turn passes to the owner, and the owner's answer starts the next turn with
  `--resume`. Stream-json is still how a turn runs, because it is the only format carrying the limit
  event and the approval requests.
- **Approvals during a turn are answered by policy, not by the owner.** The runner answers
  `can_use_tool` from the item's rules (what the phase allows). Anything outside them is denied with
  a message telling the agent to stop and ask, which ends the turn with the question for the owner.
- **The runner controls what each session loads.** A bare "Reply OK" turn used 168,780 input tokens
  (mostly cache) with the user's settings, plugins and claude.ai connectors loaded, and 6,622 with
  `--setting-sources project --strict-mcp-config --disable-slash-commands`. The runner passes the
  sources and MCP servers it means to, per project, and never inherits the host user's whole setup by
  accident. Which plugins a project's sessions do load (the owner's standing rules among them) is set
  in that project's configuration in Lenny.
- **The runner starts Claude with a clean environment.** Started from inside another Claude Code
  session, the child inherited that session's variables (among them `ANTHROPIC_BASE_URL`) and failed
  to authenticate; started with only `HOME`, `PATH` and `LANG`, it used its own sign-in.

## Not settled yet

- `--bare` cannot be used with a claude.ai sign-in: it skips that sign-in and reports "Not logged in".
  Minimal sessions use the flags above instead.
- Whether the limit event also carries the five-hour window: only `seven_day` was present in this
  run.
- Whether an `AskUserQuestion`-style question can reach the host as a structured request. Ending the
  turn with the question in prose works today and is what the design above relies on.
- The sign-in is the owner's claude.ai account on the work host, so every run counts against the
  owner's limits. How the runner's unix user gets its own sign-in is part of the Hosts slice.
