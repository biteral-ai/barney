# Providers

The AI providers Barney runs turns with, behind one port so another program is one more adapter
(`docs/decisions/2026-11-27-providers.md`): Claude Code, and Google's Gemini through opencode
(`docs/decisions/2026-11-29-opencode-google.md`).

## The model

- **`Domain/Provider/Provider`**: key (`claude`, never changes), the name the owner gave it
  (1 to 60 characters, may repeat: one provider per account), kind (`ProviderKind`: the program,
  and whose models for a program that drives several: `claude-code`, `opencode-google`),
  the pinned version with its release checksum, how it is paid for (`CredentialKind`: subscription token or API key) and the
  credential (encrypted with the shared kernel's `Secrets`), when a turn found that credential
  refused (`credentialRefusedAt`: an expired or revoked token, a deleted key; cleared by a new
  credential or a turn let in), the limits it last reported
  (weekly and five-hour windows: share used, when it starts again, when reported), and what its
  turns cost this month and today (UTC, US dollars; `spend()`, starting again at each new month
  and day; `spendingSince()`), and the models its account offers as the last check of the
  credential listed them (`models`, JSON of `ProviderModel`s: id, name, `current`, context window,
  image input, effort levels, each null when the listing does not say; `modelsListedAt`), with
  the check's state (`checkingSince` while queued, `checkProblem` when it could not tell). A
  listing replaces the models as a whole and clears a refusal; a refusal or a failure keeps the
  last listing. Also the credential's last four characters (`credentialHint`, kept apart when it
  is pasted, so showing them never decrypts it), the provider's words for a refusal
  (`credentialProblem`), and for a turn it refused for another lasting reason (`rejection`,
  `rejectedAt`: no credit left, no access; cleared by a turn that goes through or a new credential).
- The credential is never part of a read model. Only `PrepareTurnQuery` and the check
  (`CheckCredentialWorkHandler`) decrypt it; `PreparedTurn`'s `__debugInfo` hides it.

## Where things are

- **`Application/Port/AgentProgram`**: what an adapter does: the release checksum of a version,
  the Dockerfile lines that install it (checked against that checksum), the kinds of credential it
  takes (`credentialKinds()`; `SetProviderCredentialHandler` refuses another) and the environment
  variable for each, the files it needs in the turn's folder (`turnFiles()`) and the command line of
  one turn (`TurnRequest`), reading a turn's output (`TurnOutcome`: reply, session id, tokens per
  model, limits, and the turn's cost as the program reckons it at list prices: Claude Code's
  `total_cost_usd`, the sum of opencode's steps' `cost`; given the model the turn started with,
  for a program whose output does not name it), whether a provider paid with a kind of credential
  has limits over time windows (`reportsLimits(CredentialKind)`: only Claude with a subscription
  token; an API key is paid per token, so the screens show its spending instead), and its effort
  levels
  (`effortLevels()`, lowest first, empty when it has none, and `recommendedEffort()`; Claude Code:
  low, medium, high, xhigh, max, medium recommended, passed as `--effort`, an unknown level never
  passed on). The account's models (`ProgramCatalog::listModels()`: one request to the
  provider's models listing, which spends no tokens; `CredentialRefusedByProvider` when it refuses
  the credential; the newest of each family marked current). Its own list (`models()`, and
  `defaultModel()`; Claude Code: Fable 5.2, Opus 5.5, Sonnet 5.5 the default, Haiku 5.5; opencode:
  Gemini 4 Neon the default, Gemini 3.5 Flash Lite) is used only before any listing. The model is
  chosen per message in the box (Runs' `Runs:Model`) and carried in `TurnRequest::$model`.
  **`Application/ModelChoice`** is the one policy for what a turn may run on, for the box
  (`ModelsQuery`: current models, the rest as `more`, the default, each model's effort levels) and
  for the turn (`PrepareTurnQuery`, `ReadTurnQuery`): a model not offered becomes the default, an
  effort level the model refuses is dropped (the program's own default). `EffortLevelsQuery`
  answers the program's levels. `AgentPrograms` picks the adapter for a kind.
- **`Application/Port/TurnRequest`** says nothing in any program's terms: `ToolAccess` (`None`,
  `ReadOnly`), the turn's folder, and whether it holds Barney's guidance (`instructions.md`) and
  skills (`skills/<name>/SKILL.md`, the Agent Skills layout). Runs writes those; the adapters map
  them.
- **Commands**: `AddProviderCommand` (Settings: a kind, a name and a credential together; pins
  the program's `testedVersion()`; the key is made from the name,
  Shared's `KeyFromName`, `-2`, `-3`... when taken; answers the key; queues the check),
  `CheckCredentialCommand` (marks the check under way and queues `CheckCredentialWork` on the
  quick worker; also sent by a new credential and by `RefreshModelsCommand`, once a day from
  `Infrastructure/Schedule/ProvidersSchedule`, transport `scheduler_providers`),
  `ConfigureProviderCommand` (the console: add by key, named after it, or pin another version;
  fetches the checksum once), `SetProviderCredentialCommand` (its check, a kind the program takes
  and the look of a token, is `CredentialPolicy::store`, shared with adding one; then the
  credential is checked with the provider),
  `RemoveProviderCommand` (refused while a project uses it: `ProviderUsers` port, answered by
  Environments, `ProviderInUse` naming them; the ledger keeps its turns), `ConfigureProviderCommand`
  publishing `ProgramUpdated` when an existing provider changes version (Environments rebuild),
  `ReportLimitsCommand`, `RecordSpendingCommand`, `ReportCredentialCommand` (all sent by Runs'
  `TurnStepper` when a turn ends; the last when the turn was refused its credential, or let in). **Queries**: `FindProviderQuery`,
  `ProviderImageQuery` (for Environments), `PrepareTurnQuery` and `ReadTurnQuery` (for Runs).
- **`Infrastructure/ClaudeCode/ClaudeCodeProgram`**: the models from `api.anthropic.com/v1/models`
  (an API key as `x-api-key`, a subscription token as a bearer token with the
  `anthropic-beta: oauth-2025-04-20` header; 401 and 403 are a refusal), page by page; ids
  `claude-<family>-...` only, families most capable first (Fable, Mythos, Opus, Sonnet, Haiku), the
  newest by `created_at` current, the name without "Claude ", the effort levels of `--effort` the
  model's `capabilities.effort` accepts. Releases from
  `downloads.claude.ai/claude-code-releases/<version>/manifest.json` (linux-x64 checksum); the image
  downloads `<version>/linux-x64/claude` to `/usr/local/bin`, checks it, and turns auto-update off.
  A turn is `claude -p ... --output-format stream-json --verbose --setting-sources project
  --strict-mcp-config --permission-mode dontAsk --tools X --allowed-tools X`, plus `--resume`,
  `--append-system-prompt-file` and `--plugin-dir` when given. `ReadOnly` is `Read,Grep,Glob,Skill`.
  The skills reach it as a plugin: `turnFiles()` adds `.claude-plugin/plugin.json` to the turn's
  folder, which `--plugin-dir` then names. Credentials: `CLAUDE_CODE_OAUTH_TOKEN` (a token from
  `claude setup-token`) or `ANTHROPIC_API_KEY`. A refused credential is the result's
  `api_error_status` 401 (`TurnOutcome::$credentialRefused`; seen 2026-11-30 with Claude Code
  2.1.289 and an invalid token: `"error":"authentication_failed"`, "401 OAuth access token is
  invalid"). `claude setup-token` makes tokens valid for a year and takes no option to change it;
  the token says nothing of its expiry, so Barney learns of it from the first turn refused.
- **`Infrastructure/Opencode/OpencodeGoogleProgram`** (kind `opencode-google`): releases from
  opencode's GitHub releases (`anomalyco/opencode`), the `opencode-linux-x64-baseline.tar.gz` file
  and the SHA-256 digest GitHub gives for it; the image extracts `opencode` to `/usr/local/bin`,
  with auto-update, LSP downloads and default plugins off. A turn is `env
  OPENCODE_CONFIG_CONTENT=<json> opencode run --format json --agent barney --model google/<model>
  [--session <id>] -- <message>`; the JSON is the turn's whole configuration, merged after the
  repository's: permissions `*` denied first, then `read`, `glob`, `grep`, `list`, `skill`
  allowed, at the top and on the `barney` agent, `external_directory` only the turn's folder;
  `instructions` and `skills.paths` pointing into the turn's folder. The light model is
  `gemini-3.5-flash-lite`. Credential: `GEMINI_API_KEY` (a
  Google AI Studio key) only. The output's events (`step_start`, `text`, `tool_use`,
  `step_finish`, `error`) carry `sessionID`; the reply is the last step's text; the tokens are
  every `step_finish`'s, with reasoning added to output (opencode counts input without the cached
  part, output without the reasoning). No limits, no effort levels. The models from
  `generativelanguage.googleapis.com/v1beta/models` (the key in `x-goog-api-key`, never in the
  address; 400, 401 and 403 are a refusal), those that `generateContent` named
  `gemini-<version>[-<family>]`; the newest stable version of each family current (a preview,
  `exp`, `latest` or numbered snapshot never is); the listing says nothing of images or effort.
- **Console**: `barney:providers:configure <key> <version> [--kind]`,
  `barney:providers:credential <key> [--kind]` (asks without showing, or reads standard input),
  `barney:providers:show <key>`.
- Table `providers_provider`.
- **Settings, Providers** (`Presentation/Http/ProvidersController`): opens on its empty state. +
  (`/settings/new/providers`) shows every kind as a banner (`Providers:Choice`, the logo from
  `provider_logo`); one (`/settings/new/providers/<kind>`) asks its name (the kind's name by
  default) and its credential (`Providers:Credential`: the kind of credential when the program
  takes more than one, the `claude setup-token` command, or a link to the page that makes the key,
  `provider_key_page`), then lands on the provider's page
  (`docs/decisions/2026-11-30-providers-from-the-project.md`). A provider's page
  (`docs/decisions/2026-11-30-removing-and-credentials.md`) says in one line how the credential
  stands (its kind and last four characters, the models found and when) and follows the check while
  it runs (`refresh_controller.js`); the field shows only to reconnect a refused credential (with
  the provider's words) or, folded, to replace it; a turn refused for another reason and a usage
  limit reached (from the reported windows) show as notices. It checks again on demand, offers
  "Update to X" only when Barney's tested version is newer than the pinned one (`newerVersion`;
  never a typed version), removes the provider (`/settings/providers/<key>/remove`, the confirm
  dialog with this page's token), and shows its
  default model, its models as a table (`Providers:Models`: current ones first, the context window
  and longest answer short, as "1M", images, the effort levels) and, as it is paid for, its last reported limits (a subscription) or its
  spending this month and today (an API key). The left column's
  `Providers:Usage` shows the same for every provider (`usage.css`, its week as a `Meter`).
  Its logo shows in the list and its page's heading. A refused credential shows as a red link
  above the usage in the left column, to the provider's page, which says so above the field.

## Gotchas

- A subscription token (`claude setup-token`) reads Anthropic's models listing as a bearer token
  with the OAuth beta header: verified on sarge, 2026-11-30 (14 models, effort and images given).
- A model listed by the provider may be newer than the pinned program knows: Claude Code takes any
  `--model`, but an unknown one fails the turn with the program's message.

- Pinning another version changes nothing in running environments until they are created again
  (`barney:environments:create`), which rebuilds the image.
- With a subscription token and no model named, Claude Code 2.1.289 chose `claude-sonnet-5-5` in
  the first real turn (2026-11-27), which is why it is the default. Every turn now names its model.
- Fable 5.2 is listed (owner, 2026-11-30) but has not run a real turn yet: if Claude Code or the
  subscription refuses it, the turn fails with the program's own message.
- Only the weekly window was reported in the first real turn; the five-hour window may not appear.
- opencode 1.19.6 has not run a real turn yet (2026-11-29): the adapter was written from its source.
  Check the first one (`barney:runs:try`) before relying on it.
- opencode's refused key is not recognised yet (its error output was not seen): its turns fail
  with opencode's own message and the provider is not marked.
- opencode 2 changes the configuration's format (permissions as a list, `shell` for `bash`):
  pinning a 2.x version needs this adapter changed, not only a new version.

## Tests

`tests/Providers/Infrastructure/ClaudeCodeProgramTest` (a turn's tools and settings, the skills as a
plugin, the image's checksum, reading tokens, cost and limits, limits only for a subscription),
`OpencodeGoogleProgramTest` (a read-only
turn denies first, on the agent and at the top; the light turn; API key only; the release digest
and the image; reply, tokens and cost); both also the models listing (current per family, the
credential's header, a refusal), `tests/Providers/Application/ModelChoiceTest` (a turn runs on an
offered model only, an effort the model refuses is dropped), `tests/Settings/ProviderWizardTest`
(added from a name and key, checked at once, a refusal shown until a key is let in, an unreachable
provider keeps its models), all mutation-checked, `tests/Providers/Domain/ProviderSpendingTest` (per UTC month
and day), `tests/Providers/Presentation/UsageAsPaidForTest` (the week only for a subscription,
spending for an API key, in the left column and Settings; mutation-checked), and
`tests/Runs/Application/TryingATurnTest` for both programs; a refused token:
`tests/Conversations/ConversationTest` (marked by a 401 only, ended by a turn let in) and
`tests/Providers/Presentation/RefusedCredentialTest` (the left column, the page, a new token ends
it); both mutation-checked.
