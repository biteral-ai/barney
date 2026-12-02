# Barney, Claude working notes

## TL;DR

Barney (a Biteral project; called Lenny until 2026-11-28) is the owner's interface to AI agents
working on their projects: the jobs of each project, a
conversation per job, proposals, decisions and approvals, and a ledger of every action and the
tokens it cost. Symfony 8.1 on PHP 8.4 and FrankenPHP, SQLite, Tabler, one container. It never
runs git, ssh or an AI itself: a separate runner on the work host does, reached over SSH.

Read `docs/architecture.md` before any non-trivial change, and `docs/context-map.md` to find the
note of the area you are about to touch.

## Engineering rules (binding, owner 2026-11-27)

The rules of the owner's Llorenç Herrera photographic fund project, adopted as they are, with the
three differences in `docs/decisions/2026-11-27-engineering-rules.md`.

1. **Strict hexagonal DDD.** Each bounded context in `app/src/<Context>/` has `Domain`,
   `Application`, `Infrastructure` and `Presentation`.
2. **The Domain is plain PHP**: no framework, no other context. Doctrine mappings are XML files in
   Infrastructure, never attributes on domain classes.
3. **CQRS.** Commands and queries are separate models on separate Messenger buses; handlers are
   thin and single-purpose; domain events carry effects across contexts.
4. **Contexts meet only through each other's Application layer** (commands, queries, read models,
   ports, events), each allowed dependency listed in `app/deptrac.contexts.yaml`.
5. **The dependency rule is enforced by deptrac** (`app/deptrac.yaml` for layers,
   `app/deptrac.contexts.yaml` for contexts), not by convention.
6. **Typed UUID v7 ids, UTC everywhere, no personal data in logs.**
7. **PHPStan at max level, php-cs-fixer, `declare(strict_types=1)` in every file.**
8. **`task ci` passes before any commit.** Fix the cause; never add an ignore.
9. **The dev environment is driven through the Taskfile only.** A new capability is a task.
10. **Every class, port, adapter, handler and non-trivial method has a docblock**: its layer and
    context, its purpose, the invariants it protects, and why.
11. **A `CLAUDE.md` per context**, listed in `docs/context-map.md`: read it before working there,
    update it in the same change.
12. **`docs/architecture.md` is normative**; every decision that shapes Barney gets a dated file in
    `docs/decisions/` (amend by adding, never by rewriting).
13. **English** for code, comments, documents and commit messages.
14. **Tests protect what matters**: critical paths, data isolation between projects, security
    measures, business rules. Never cosmetics. Each test says in one line what it protects.
15. **The interface is built only from components** (Twig components in `app/templates/components/`,
    documented in its README). The look is Tabler's theme variables, never per-component overrides.
16. **No one-off CSS, no inline styles.** A visual need Tabler lacks becomes a component with its
    own stylesheet in `app/assets/styles/components/`. Extend a component when the purpose is close,
    create one when it differs, ask when unclear.
17. **Every string is translatable** (`app/translations/`); nothing specific to one project or one
    customer is hard-coded.
18. **When in doubt, stop and ask the owner.** Never assume.
19. **Screens say little** (owner, 2026-11-28). A help text is one short clause holding only what
    the person cannot tell from the label and needs to fill the field or to avoid a loss (a
    format, a limit, "it cannot change later"). No advice, no explaining how Barney works inside,
    nothing the label, the placeholder or the page's title already says. When unsure, leave it out.

## Security and reliability

The principles are the plugin's standing rules (section "Security and reliability"); this is how
Barney meets each one, built by the hardening of 2026-11-29
(`docs/decisions/2026-11-29-hardening.md`) and the review of 2026-12-01
(`docs/decisions/2026-12-01-review-fixes.md`, which also lists what is left, each the owner's
call: the provider's credential inside the container, a work host that holds nothing else,
services published on every interface, HTTPS). Use these, never a second way around them.

- **Escaped**: Twig's autoescape; `|markdown` for an agent's text (`MarkdownExtension`,
  `SafeLinkRenderer`). Never `|raw` on it.
- **Scripts**: `ContentSecurityPolicy` and `SecurityHeadersListener` on every answer; an inline
  script carries `nonce="{{ csp_nonce() }}"`; behaviour is a Stimulus controller. A new stylesheet
  is a `<link>` in `base.html.twig`'s list, never an import in `app.js` (it would become a `data:`
  module the policy refuses).
- **Forms**: `FormGuard`. `EveryFormNeedsItsTokenTest` reads the router, so a new route is covered
  without touching the test.
- **Confirmed**: `<twig:Access:Confirm />` in the form, `ConfirmIdentityCommand` in the controller
  before anything else. A code works once (`UsedCodes`, shared with the sign-in). What can show or
  replace a project's private files asks too (replacing or removing one, changing its commands),
  and so does trusting a work host's key.
- **Limited**: a named limiter in `rate_limiter.yaml`; sign-in through `SignInLimiter`.
- **Scoped**: every read and write takes the project; another project's item is `NotFound`. A new
  write gets its case in `WritesReachTheirOwnProjectTest`. Each project's container has its own
  network and process cap (`DockerProjectContainers`).
- **Secrets**: `Secrets` (sealed at rest); `RedactSecretsProcessor` keeps them out of the logs (a
  new secret field its `SECRET_KEYS` does not match is added there).
- **Validated**: patterns end in `$/D`; values for a shell or a container are checked against their
  shape; an agent's message goes after `--`.
- **Capped**: `BackupCipher` (encrypted, bound to the backup's name and manifest), the caps in
  `BackupFiles` and `Images`, `TurnStepper::CHUNK` and `MAX_JOURNAL` for what a host prints.
- **Queued**: `WorkQueue`; a turn is a step that queues itself again (`TurnStepper`); an
  environment's step is one piece of work on the `steps` transport, followed while it runs
  (`StepRunner`, `FollowedStep`). A part that refreshes uses `refresh_controller.js` (an `id`,
  `data-refresh-slot`; `data-refresh-also` on another part to bring up to date, never one holding
  a form; `data-refresh-stamp` to load the whole page again when it changes), and no page asks a
  host anything (a container's state comes from the sampler's figures).
- **Closed**: `TurnStepper` fails, stops (whole process group) and tidies on any failure, and
  `TurnAnnouncer` always tells its conversation; `ExpireStaleTurns` sweeps every five minutes. An
  environment's step runs as a process group Barney ends at its time limit, on "Stop" and after
  `ExpireStaleSteps` (every minute) found its worker gone; a message given twice never runs a step
  twice. Failed messages go to the `failed` transport.
- **Atomic**: one command for several aggregates (`AddProjectWithEnvironmentCommand`); a change
  while in use is refused (`TurnsInProgress`, an environment's `isBusy`: a step asked for or
  running, under an id only its own work can end).
- **Tested**: each measure's test is named above or in its context's note.
- **Clean**: the ports as `AgentProgram` was split (`ProgramRelease`, `ProgramCredentials`,
  `TurnDriver`, `TurnReader`); a shared policy is one class (`CredentialPolicy`), a shared read
  model one builder (`ProviderViews`); stand-ins used twice live in `tests/Support`; a translation
  key built from a value gets its list in `TranslationKeysTest`.

## House style

- **Tabs** for indentation in PHP, Twig, JS and CSS (php-cs-fixer enforces it for PHP). YAML uses
  spaces, as the format requires.
- **No spaces around `.`**, no padding to line things up (php-cs-fixer).
- No em-dashes anywhere.

## Dev environment

| Need | Command |
|---|---|
| First run on a new machine | `task install -- you@example.com "Your Name"`: keys, database, your setup link |
| Start | `task up` (the app and the worker), then http://sarge:8490 (open to the private network, LAN and WARP; sarge's `/etc/nftables.conf` accepts 8490). Every page asks for a sign-in |
| A work host | `task console -- barney:hosts:add sarge Sarge 192.168.45.11` (prints what to run as root there), then `barney:hosts:trust sarge`, `barney:hosts:check sarge` |
| A project's environment | `barney:environments:configure <project> sarge git@github.com:owner/repo.git --setup="make init"`, then `barney:environments:create`, add the printed deploy key on GitHub, `barney:environments:clone`, `barney:environments:run <project> setup` |
| An AI provider | Settings, AI providers, +: the name and key; Barney checks the key with the provider and lists the account's models. Each project chooses its provider in Settings, Projects (and switches it on its page). By console: `barney:providers:configure claude 2.1.289`, then `barney:providers:credential claude` (paste a `claude setup-token` token), and `--provider=claude` on the environment. Gemini: `barney:providers:configure gemini 1.19.6 --kind=opencode-google --model=gemini-4-neon`, `barney:providers:credential gemini --kind=api-key` (a Google AI Studio key) |
| Instructions | `barney:instructions:write <global|project> <guide|rule|skill> <name> [--description=...] < file.md` |
| Ask a project's agent | `barney:runs:try <project> "<question>"` (reads only) |
| Sign in without the authenticator (development only) | `BARNEY_DEV_PASSWORD_ONLY=1` in `app/.env.local`; ignored unless `APP_ENV=dev`; every page then shows the "dev" badge |
| Let someone in | `task console -- barney:access:invite <email> "<name>"` prints a one-time setup link (one hour). The same for a lost phone or password: their old access stops at once |
| Everything that must pass | `task ci` |
| Console | `task console -- <command>` |
| Add a project / open a job | `task console -- barney:projects:add litmind Litmind`, `task console -- barney:jobs:open litmind "Title" --source=sentry` |

`app/.env.local` (never committed) holds this installation's `APP_SECRET` and `BARNEY_SECRETS_KEY`;
losing the second makes every stored secret unreadable.

The `task` binary (taskfile.dev) is not installed on sarge yet; until it is, run the commands a
task lists with `docker exec barney-app sh -c 'cd /app && ...'`.

## Deploying

Not deployed anywhere yet.

## Production access (exceptions to the global rule 1)

None. Until the owner opens something for this project and it is written here in their words,
its production is off limits, reads included.

## Gotchas

- **Two names keep the app's first name, Lenny, on purpose.** The labels that derive the secrets' keys
  (`lennyenc`, `lennyfpr` in `Shared/Infrastructure/Secrets/SodiumSecrets`): changing either makes
  every stored secret unreadable. And what already exists on a work host keeps the name it was given
  there (sarge's Linux account `lenny`, the host's `unix_user`). `docs/decisions/2026-11-28-barney.md`.
- **The worker runs code it loaded at start.** After changing PHP code or clearing the dev cache,
  restart them (`docker restart barney-worker barney-worker-quick barney-worker-steps`; `task up` does it). It stops cleanly after the step
  it is doing (pcntl), at most ten minutes.
- **Settings is the way in** for hosts, providers, projects, instructions and people; the console
  commands stay for scripts and recovery.

- **A Twig component's content cannot define a page block, and a component's blocks cannot be
  passed through another component's content.** A screen is one `<twig:Page>` with its named
  blocks (`actions`, `list`, `details`) written directly inside it.
- **The SQLite file is `app/var/data/barney_<env>.db`.** Tests build a fresh schema from the
  mappings for every test (`tests/Support/FreshDatabase`); `doctrine:schema:validate` in `task ci`
  keeps the migrations in step with the mappings.

## Pointers

- Architecture: `docs/architecture.md`
- Context notes: `docs/context-map.md`
- Decisions: `docs/decisions/`
- How a feature is added: `docs/adding-a-feature.md`
- Components: `app/templates/components/README.md`
- Memory: `.agent/memory/`; papercuts: `.agent/papercuts.md`
