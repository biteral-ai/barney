# Providers

The AI providers Barney runs turns with, behind one port so another program is one more adapter
(`docs/decisions/2026-11-27-providers.md`). Claude Code is the first.

## The model

- **`Domain/Provider/Provider`**: key (`claude`, never changes), kind (`ProviderKind`, the program),
  the pinned version with its release checksum, an optional model (the program's default
  otherwise), how it is paid for (`CredentialKind`: subscription token or API key) and the
  credential (encrypted with the shared kernel's `Secrets`), and the limits it last reported
  (weekly and five-hour windows: share used, when it starts again, when reported).
- The credential is never part of a read model. Only `PrepareTurnQuery` decrypts it, into a
  `PreparedTurn` whose `__debugInfo` hides it.

## Where things are

- **`Application/Port/AgentProgram`**: what an adapter does: the release checksum of a version,
  the Dockerfile lines that install it (checked against that checksum), the environment variable
  for each kind of credential, the command line of one turn (`TurnRequest`), and reading a turn's
  output (`TurnOutcome`: reply, session id, tokens per model, limits), and its effort levels
  (`effortLevels()`, lowest first, empty when it has none, and `recommendedEffort()`; Claude Code:
  low, medium, high, xhigh, max, medium recommended, passed as `--effort`, an unknown level never
  passed on). `EffortLevelsQuery` answers them for a provider. `AgentPrograms` picks the adapter
  for a kind.
- **Commands**: `ConfigureProviderCommand` (add, or pin another version; fetches the checksum
  once), `SetProviderCredentialCommand`, `ReportLimitsCommand`. **Queries**: `FindProviderQuery`,
  `ProviderImageQuery` (for Environments), `PrepareTurnQuery` and `ReadTurnQuery` (for Runs).
- **`Infrastructure/ClaudeCode/ClaudeCodeProgram`**: releases from
  `downloads.claude.ai/claude-code-releases/<version>/manifest.json` (linux-x64 checksum); the image
  downloads `<version>/linux-x64/claude` to `/usr/local/bin`, checks it, and turns auto-update off.
  A turn is `claude -p ... --output-format stream-json --verbose --setting-sources project
  --strict-mcp-config --permission-mode dontAsk --tools X --allowed-tools X`, plus `--resume`,
  `--append-system-prompt-file` and `--plugin-dir` when given. Credentials: `CLAUDE_CODE_OAUTH_TOKEN`
  (a token from `claude setup-token`) or `ANTHROPIC_API_KEY`.
- **Console**: `barney:providers:configure <key> <version> [--kind] [--model]`,
  `barney:providers:credential <key> [--kind]` (asks without showing, or reads standard input),
  `barney:providers:show <key>`.
- Table `providers_provider`.
- **Settings, Providers** (`Presentation/Http/ProvidersController`): add one (the version Barney
  was last tested with is proposed, `TESTED_VERSION`), store its credential (a password field,
  never shown back), change its version or model, see its last reported limits.

## Gotchas

- Pinning another version changes nothing in running environments until they are created again
  (`barney:environments:create`), which rebuilds the image.
- With a subscription token and no model set, Claude Code 2.1.289 chose `claude-sonnet-5-5` in the
  first real turn (2026-11-27). Set `--model` to choose.
- Only the weekly window was reported in the first real turn; the five-hour window may not appear.

## Tests

`tests/Providers/Infrastructure/ClaudeCodeProgramTest` (a turn's tools and settings, the image's
checksum, reading tokens and limits).
