# Architecture

Normative: code that disagrees with this document is wrong, or this document is updated in the
same change.

## System overview

    the owner's browser
           │ HTTPS, private network or login
           ▼
    ┌──────────────────────┐         SSH (a key that only reaches the runner)
    │ Barney app            │ ───────────────────────────────────────────────┐
    │ Symfony, SQLite      │                                                │
    │ screens, decisions,  │                                                ▼
    │ ledger, tokens       │                                  ┌──────────────────────────┐
    └──────────────────────┘                                  │ work host (sarge)        │
           │ GitHub App (barney[bot])                          │ runner: starts and stops │
           ▼                                                  │ AI turns, reports events │
    the projects' issues                                      │ and tokens, hands back   │
                                                              │ diffs and files          │
                                                              │ provider adapters:       │
                                                              │ Claude, Gemini (opencode)│
                                                              │ repositories, tests      │
                                                              └──────────────────────────┘

- **The app** records, shows and stores decisions. It never runs git, ssh to production, or an AI
  itself. The one call it makes to an AI provider is checking a credential: the provider's models
  listing, which spends no tokens, from the quick worker
  (`docs/decisions/2026-11-30-providers-from-the-project.md`). A compromised app can lie to the owner and send words to an agent; it cannot reach
  production, because the work host's guards (deny rules, hooks, a runner user without production
  credentials) stay in force whatever it sends. This holds for a work host that holds nothing but
  projects: Barney's key there reaches its whole Docker, so a host that also holds other access
  puts that access within Barney's reach (`docs/decisions/2026-12-01-review-fixes.md`).
- **The work host** runs nothing of Barney's: the app drives its Docker over SSH with a key that
  can only talk to Docker (Hosts context), and each project lives in its own Sysbox container
  there (Environments context; `docs/decisions/2026-11-27-building-on-project-containers.md`).
- **Providers** sit behind one contract (`AgentProgram`): install the program in a project's
  image, build a turn's command, read what it printed (reply, tokens, limits).
  The contract speaks no program's terms (read-only or no tools; guidance and skills as files in
  the turn's folder). Claude Code and Gemini through opencode are built; another provider is one
  more adapter, with no change to the app's screens or database
  (`docs/decisions/2026-11-27-providers.md`, `docs/decisions/2026-11-29-opencode-google.md`). How the runner drives Claude (one process
  per turn, resumed by session id; tokens, the weekly limit and tool approvals over stream-json) was
  tried on 2026-11-27: `docs/decisions/2026-11-27-claude-conversations.md`.

## One project at a time

Every piece of data belongs to one project, and the interface shows one project at a time
(owner, 2026-11-27). `ProjectId` is in the shared kernel because every context scopes by it.
Every page asks the Projects context's `CurrentProject` port for the project and scopes its
queries to it; every repository read takes the project, so another project's data is never even
loaded. A job of another project answers 404, like one that does not exist. Pinned by
`tests/Jobs/Presentation/JobListShowsOneProjectTest`.

## Bounded contexts

| Context | What it owns | Status |
|---|---|---|
| Shared | The shared kernel: typed ids (`ProjectId`), the clock, domain exceptions, the three buses, `Secrets` (encryption and fingerprints with the installation's key), the health check, the `waited` filter | Built |
| Projects | The projects and which one the person is looking at | Built: add, list, choose, remove (every context deletes its share on `ProjectRemoved`, after any could refuse on `ProjectRemoving`; `docs/decisions/2026-11-30-removing-and-credentials.md`) |
| Jobs | Work jobs: their phase and turn, their titles, folders and archive | Built: open, start by writing, titles, folders, archive, delete; the job list |
| Conversations | The messages of a job, drafts and studies attached to it | Built: messages, Barney's answers, the thread on the job's page |
| Runs | What the roles did on a job: each turn, its actions, its tokens; naming a job | Built: turns in the worker, followed live, resumed, the ledger; read-only; namings on the quick worker |
| Providers | The AI providers: program and pinned version, credential, last reported limits, the models the account offers | Built: Claude Code, Gemini through opencode; added from a name and a key, which Barney checks with the provider itself, listing the account's models; a project chooses its provider (`docs/decisions/2026-11-30-providers-from-the-project.md`) |
| Instructions | The guides, rules and skills written in Barney, global or per project | Built: write, list, remove (Settings, Instructions; console) |
| Hosts | The work hosts and Barney's Docker-only SSH access to them | Built: add, trust, check, remove while no project is on it (Settings, Hosts; console) |
| Environments | Each project's container on a work host: image, volumes, clone, setup | Built: configure, create, clone, setup and start (Settings, Projects; console); a project's own network and a bound on processes; repositories on GitHub, GitLab, Bitbucket or a server of one's own, always over SSH (`docs/decisions/2026-12-01-repository-hostings.md`); private files, sealed and put in the clone at each step (`docs/decisions/2026-12-01-private-files.md`); steps asked for under an id, followed, stoppable and swept (`docs/decisions/2026-12-01-steps-followed.md`); why a step stopped, with its remedy, and what would stop it told before it runs (`docs/decisions/2026-12-01-saying-why.md`); a project's page a wizard until it is ready (`docs/decisions/2026-12-01-guided-setup.md`) |
| Storage | The installation's S3 or S3-compatible bucket, its folders (`project-logos/`, `profile-images/`, `backups/`), pictures served through Barney | Built: connect and check, pictures (`docs/decisions/2026-11-28-storage-and-backups.md`) |
| Backups | Backing the database and the sealed installation key up into the bucket on a schedule, keeping the last N or all; restoring | Built: passphrase, plan, back up now, restore (screen and console) |
| Dashboard | Nothing: it reads the others' queries into one live picture of the installation | Built: the map, polled every two seconds (`docs/decisions/2026-11-29-dashboard.md`); a new installation's welcome and the first steps in the left column until the first job |
| Terminals | Nothing: it reads the others' queries into the terminal logs panel under every screen | Built: each environment's step output as a tab, polled every two seconds (`docs/decisions/2026-12-01-terminal-logs-panel.md`) |
| Access | People, signing in with a password and an authenticator code, setup links, recovery codes | Built: invite, set up, sign in, sign out; roles planned |
| GitHub | The issue mirrored for each job | Planned |
| Settings (not a context: each section lives in its context's Presentation) | The screens and wizards that configure the above | Built: projects, hosts, providers, instructions, people, storage, backups (`docs/decisions/2026-11-27-setup-wizards.md`); each opens on what it holds, adding behind + (`docs/decisions/2026-11-29-settings-open-empty.md`) |

Each context has a `CLAUDE.md` (index: `docs/context-map.md`).

## Layers inside a context

    Presentation ─▶ Application ─▶ Domain        Infrastructure ─▶ Application ─▶ Domain

- **Domain**: aggregates, value objects, enums, domain exceptions, repository interfaces. Plain
  PHP, the shared kernel's Domain, nothing else.
- **Application**: commands, queries and their handlers (`#[AsCommandHandler]`,
  `#[AsQueryHandler]`), read models (`*View`), ports other contexts may use. No framework except
  the handler attributes.
- **Infrastructure**: Doctrine repositories and XML mappings, id column types, session and other
  adapters.
- **Presentation**: HTTP controllers, console commands, Twig components with a PHP class. Talks
  to the Application only (buses, read models, ports); may name its own context's Domain enums.

Enforced by `app/deptrac.yaml` (layers) and `app/deptrac.contexts.yaml` (contexts), both in
`task ci`.

## Buses (CQRS)

`config/packages/messenger.yaml`: `command.bus` (validation, one Doctrine transaction per command),
`query.bus` (validation), `event.bus` (an event may have no subscriber), all synchronous; and
`work.bus` for work on a host, queued with the `WorkQueue` port (which may delay it) and done by
three workers, each on its own transport in the database: `Work` on `work` (the `worker`
service: the agents' turns, followed a step at a time, each step a message that queues the next,
so no worker waits on a turn), `LongWork` on `steps` (`worker-steps`: an environment's build,
clone and setup, up to an hour in one piece), and `QuickWork` on `quick` (`worker-quick`: naming a
job, a backup, a provider's credential checked), which also consumes the schedules
(`scheduler_backups`: a backup when due; `scheduler_runs`: turns left open past their time are
failed; `scheduler_providers`: every provider's credential checked and its models listed again,
once a day). A message whose handler throws is
kept in the `failed` transport; one a killed worker never finished is given again after
`redeliver_timeout`. The work bus has no transaction middleware: its handlers save as they go. Callers use the shared kernel's
`CommandBus`, `QueryBus` and `EventBus` ports, which unwrap Messenger's failure wrapper so a broken
rule arrives as the domain exception itself.

Beside the workers, the `sampler` service (`barney:environments:sample`) runs no messages: it
keeps a `docker stats` stream open per project container and leaves what they use in
`var/state/figures.json`, for the pages to read (`app/src/Environments/CLAUDE.md`, "Figures").

## Persistence

SQLite, one file per environment (`app/var/data/barney_<env>.db`), in write-ahead-log mode with a
ten-second busy timeout (`Shared\Infrastructure\Doctrine\SqliteConcurrency`), so the app and the
worker read and write it at the same time. Tables are prefixed with their
context (`projects_project`, `jobs_job`). Ids are UUID v7 stored as 36-character text through a
column type per id (`project_id`, `job_id`). Times are `datetime_immutable` in UTC. Migrations in
`app/migrations/`, generated with `doctrine:migrations:diff` and tidied by hand.

Files (project logos, profile images) live in the installation's bucket, never on the server's
disk; a picture is drawn again as WebP before it is stored. Backups copy the database with
`VACUUM INTO` into the bucket. Restoring swaps the file while every page answers 503 (the
`var/maintenance` flag, `Shared`'s `MaintenanceMode` port and `MaintenanceListener`), then
migrates it and restarts the workers (`app/src/Backups/CLAUDE.md`). In development the bucket is
the `storage` RustFS service of `compose.yaml`.

## Interface

- **Server-rendered** Twig, no single-page app, no build step: the asset mapper serves Tabler
  (pinned in `app/importmap.php`), the theme, the components' stylesheets and the Stimulus
  controllers.
- **A desktop app's window** (`Page` component; `docs/decisions/2026-11-27-tabler-layout.md`,
  `2026-11-27-redesign-and-themes.md` and `2026-11-27-jobs-and-the-left-column.md`). The left
  column is Tabler's vertical sidebar, each area in its own rounded block, and folds into a rail
  of icons and badges (owner, 2026-11-28): the current project at the top (with none chosen, as at
  the root, the project's blocks are left out and their place stays empty) (its logo, a menu
  switching to another project or adding one, its own settings behind "..."), its jobs (a new job, folders, the
  jobs in no folder, "Archived"), the week's use, and at the bottom the settings every project
  shares and who is signed in. Barney opens on the dashboard (`/`) with no project chosen. Beside it, one sheet filling the window in fixed panes that scroll on
  their own: a list when the screen has one (a Settings section's entries), the main pane, and
  details only when there are facts about what the main pane shows. Nothing else folds or hides.
- **Themes, chosen in Settings, Appearance** (`/settings/appearance`): Iris (Barney's own), GitHub
  and Solarized, light and dark, and Dracula and Nord, dark only; and light, dark or follow the
  system. Remembered by the browser (`barney.theme`, `barney.mode`) and applied before the page
  draws by the inline script in `base.html.twig`; `appearance_controller.js` changes them live.
- **Tabler is the component kit, its markup used as its demos use it** (cards with their header,
  body and footer, dropdowns, steps, sign-in card), with Tabler's own script for dropdowns, the
  sidebar and collapses. **Barney's look is Tabler's theme variables plus a few of its own, set per
  theme** (`assets/styles/themes.css`); components never carry a colour of their own. Tabler's parts are adjusted once, for every
  theme, in `assets/styles/base.css` (flat buttons, sentence-case labels, calm notices, a short
  fade on menus; `docs/decisions/2026-11-28-design-pass.md`).
  Icons are Tabler's, inlined server-side by Symfony UX Icons, with Barney's own logo and mark
  (`assets/icons/barney/`, `docs/decisions/2026-11-28-barney.md`). Two typefaces, both SIL Open Font
  License and self-hosted, so the app loads nothing from other hosts: Atkinson Hyperlegible Next for
  the text and the headings, JetBrains Mono for code. The logo is drawn from Geist's outlines.
  Conversations can be set in another, chosen in Settings, Appearance (Geist, Inter, IBM Plex Sans,
  Source Serif 4, Literata; also self-hosted, fetched only when chosen;
  `assets/styles/chat-fonts.css`). The content security policy holds every page to that
  (`Shared`'s `SecurityHeadersListener`): scripts, styles, fonts and images from Barney only, so
  an image an agent writes into a reply is never fetched (it shows as a link).
- **Components** are listed in `app/templates/components/README.md`.

## Security, now and planned

- Now: a "dev" badge on every page of a development installation, which may let people in with a
  password alone when its `.env.local` says `BARNEY_DEV_PASSWORD_ONLY=1` (never outside `dev`).
  Every page but `/health`, `/sign-in` and a setup link needs a person signed in with a
  password and an authenticator code (Access context, `docs/decisions/2026-11-27-access.md`).
  Secrets at rest are encrypted with the installation's `BARNEY_SECRETS_KEY`. Forms carry CSRF
  tokens. Barney answers on sarge's private network over plain HTTP (its firewall accepts 8490).
- Planned: HTTPS, then passkeys, before Barney is reachable from anywhere else; an approval is
  bound to one exact change (the commit's tree) and void if the change moves; everything an agent or
  Sentry wrote is shown escaped, and drafts render in a sealed frame on a separate address.
