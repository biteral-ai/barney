# Providers

The AI providers Barney runs turns with, behind one port so another program is one more adapter
(`docs/decisions/2026-11-27-providers.md`): Claude Code, and Google's Gemini through opencode
(`docs/decisions/2026-11-29-opencode-google.md`).

## The model

- **`Domain/Provider/Provider`**: key (`claude`, never changes), the name the owner gave it
  (1 to 60 characters, may repeat: one provider per account), kind (`ProviderKind`: the program,
  and whose models for a program that drives several: `claude-code`, `opencode-google`),
  the pinned version with its release checksum, an optional model (the program's default
  otherwise), how it is paid for (`CredentialKind`: subscription token or API key) and the
  credential (encrypted with the shared kernel's `Secrets`), and the limits it last reported
  (weekly and five-hour windows: share used, when it starts again, when reported).
- The credential is never part of a read model. Only `PrepareTurnQuery` decrypts it, into a
  `PreparedTurn` whose `__debugInfo` hides it.

## Where things are

- **`Application/Port/AgentProgram`**: what an adapter does: the release checksum of a version,
  the Dockerfile lines that install it (checked against that checksum), the kinds of credential it
  takes (`credentialKinds()`; `SetProviderCredentialHandler` refuses another) and the environment
  variable for each, the files it needs in the turn's folder (`turnFiles()`) and the command line of
  one turn (`TurnRequest`), reading a turn's output (`TurnOutcome`: reply, session id, tokens per
  model, limits; given the model the turn started with, for a program whose output does not name
  it), whether it reports limits at all (`reportsLimits()`), and its effort levels
  (`effortLevels()`, lowest first, empty when it has none, and `recommendedEffort()`; Claude Code:
  low, medium, high, xhigh, max, medium recommended, passed as `--effort`, an unknown level never
  passed on). `EffortLevelsQuery` answers them for a provider. `AgentPrograms` picks the adapter
  for a kind.
- **`Application/Port/TurnRequest`** says nothing in any program's terms: `ToolAccess` (`None`,
  `ReadOnly`), the turn's folder, and whether it holds Barney's guidance (`instructions.md`) and
  skills (`skills/<name>/SKILL.md`, the Agent Skills layout). Runs writes those; the adapters map
  them.
- **Commands**: `AddProviderCommand` (the wizard: a kind, a name and a credential together; pins
  the program's `testedVersion()` and its default model; the key is made from the name,
  `AddProviderHandler::keyFrom`, `-2`, `-3`... when taken; answers the key),
  `ConfigureProviderCommand` (the console: add by key, named after it, or pin another version;
  fetches the checksum once), `SetProviderCredentialCommand` (its check, a kind the program takes
  and the look of a token, is `SetProviderCredentialHandler::store`, shared with the wizard),
  `ReportLimitsCommand`. **Queries**: `FindProviderQuery`,
  `ProviderImageQuery` (for Environments), `PrepareTurnQuery` and `ReadTurnQuery` (for Runs).
- **`Infrastructure/ClaudeCode/ClaudeCodeProgram`**: releases from
  `downloads.claude.ai/claude-code-releases/<version>/manifest.json` (linux-x64 checksum); the image
  downloads `<version>/linux-x64/claude` to `/usr/local/bin`, checks it, and turns auto-update off.
  A turn is `claude -p ... --output-format stream-json --verbose --setting-sources project
  --strict-mcp-config --permission-mode dontAsk --tools X --allowed-tools X`, plus `--resume`,
  `--append-system-prompt-file` and `--plugin-dir` when given. `ReadOnly` is `Read,Grep,Glob,Skill`.
  The skills reach it as a plugin: `turnFiles()` adds `.claude-plugin/plugin.json` to the turn's
  folder, which `--plugin-dir` then names. Credentials: `CLAUDE_CODE_OAUTH_TOKEN` (a token from
  `claude setup-token`) or `ANTHROPIC_API_KEY`.
- **`Infrastructure/Opencode/OpencodeGoogleProgram`** (kind `opencode-google`): releases from
  opencode's GitHub releases (`anomalyco/opencode`), the `opencode-linux-x64-baseline.tar.gz` file
  and the SHA-256 digest GitHub gives for it; the image extracts `opencode` to `/usr/local/bin`,
  with auto-update, LSP downloads and default plugins off. A turn is `env
  OPENCODE_CONFIG_CONTENT=<json> opencode run --format json --agent barney --model google/<model>
  [--session <id>] -- <message>`; the JSON is the turn's whole configuration, merged after the
  repository's: permissions `*` denied first, then `read`, `glob`, `grep`, `list`, `skill`
  allowed, at the top and on the `barney` agent, `external_directory` only the turn's folder;
  `instructions` and `skills.paths` pointing into the turn's folder. The model defaults to
  `gemini-4-neon`; the light one is `gemini-3.5-flash-lite`. Credential: `GEMINI_API_KEY` (a
  Google AI Studio key) only. The output's events (`step_start`, `text`, `tool_use`,
  `step_finish`, `error`) carry `sessionID`; the reply is the last step's text; the tokens are
  every `step_finish`'s, with reasoning added to output (opencode counts input without the cached
  part, output without the reasoning). No limits, no effort levels.
- **Console**: `barney:providers:configure <key> <version> [--kind] [--model]`,
  `barney:providers:credential <key> [--kind]` (asks without showing, or reads standard input),
  `barney:providers:show <key>`.
- Table `providers_provider`.
- **Settings, Providers** (`Presentation/Http/ProvidersController`): opens on its empty state. +
  (`/settings/new/providers`) shows every kind as a banner (`Providers:Choice`, the logo from
  `provider_logo`); one (`/settings/new/providers/<kind>`) asks its name (the kind's name by
  default) and its credential (`Providers:Credential`: the kind of credential when the program
  takes more than one, the `claude setup-token` command, or a link to the page that makes the key,
  `provider_key_page`), then the wizard goes on in Runs (`ProviderSetupController`: projects,
  check; `docs/decisions/2026-11-29-provider-wizard.md`). A provider's page changes its credential,
  version or model and shows its last reported limits (only for a program that reports them).
  Its logo shows in the list and its page's heading.

## Gotchas

- Pinning another version changes nothing in running environments until they are created again
  (`barney:environments:create`), which rebuilds the image.
- With a subscription token and no model set, Claude Code 2.1.289 chose `claude-sonnet-5-5` in the
  first real turn (2026-11-27). Set `--model` to choose.
- Only the weekly window was reported in the first real turn; the five-hour window may not appear.
- opencode 1.19.6 has not run a real turn yet (2026-11-29): the adapter was written from its source.
  Check the first one (`barney:runs:try`) before relying on it.
- opencode 2 changes the configuration's format (permissions as a list, `shell` for `bash`):
  pinning a 2.x version needs this adapter changed, not only a new version.

## Tests

`tests/Providers/Infrastructure/ClaudeCodeProgramTest` (a turn's tools and settings, the skills as a
plugin, the image's checksum, reading tokens and limits), `OpencodeGoogleProgramTest` (a read-only
turn denies first, on the agent and at the top; the light turn; API key only; the release digest
and the image; reply and tokens), and `tests/Runs/Application/TryingATurnTest` for both programs.
