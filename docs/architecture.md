# Architecture

Normative: code that disagrees with this document is wrong, or this document is updated in the
same change.

## System overview

    the owner's browser
           │ HTTPS, private network or login
           ▼
    ┌──────────────────────┐         SSH (a key that only reaches the runner)
    │ Lenny app            │ ───────────────────────────────────────────────┐
    │ Symfony, SQLite      │                                                │
    │ screens, decisions,  │                                                ▼
    │ ledger, tokens       │                                  ┌──────────────────────────┐
    └──────────────────────┘                                  │ work host (sarge)        │
           │ GitHub App (lenny[bot])                          │ runner: starts and stops │
           ▼                                                  │ AI turns, reports events │
    the projects' issues                                      │ and tokens, hands back   │
                                                              │ diffs and files          │
                                                              │ provider adapters:       │
                                                              │ Claude first             │
                                                              │ repositories, tests      │
                                                              └──────────────────────────┘

- **The app** records, shows and stores decisions. It never runs git, ssh to production, or an AI
  itself. A compromised app can lie to the owner and send words to an agent; it cannot reach
  production, because the work host's guards (deny rules, hooks, a runner user without production
  credentials) stay in force whatever it sends.
- **The work host** runs nothing of Lenny's: the app drives its Docker over SSH with a key that
  can only talk to Docker (Hosts context), and each project lives in its own Sysbox container
  there (Environments context; `docs/decisions/2026-11-27-building-on-project-containers.md`).
- **Providers** sit behind one contract (`AgentProgram`): install the program in a project's
  image, build a turn's command, read what it printed (reply, tokens, limits).
  Claude is the first; another provider is one more adapter, with no change to the app's screens
  or database (`docs/decisions/2026-11-27-providers.md`). How the runner drives Claude (one process
  per turn, resumed by session id; tokens, the weekly limit and tool approvals over stream-json) was
  tried on 2026-11-27: `docs/decisions/2026-11-27-claude-conversations.md`.

## One project at a time

Every piece of data belongs to one project, and the interface shows one project at a time
(owner, 2026-11-27). `ProjectId` is in the shared kernel because every context scopes by it.
Every page asks the Projects context's `CurrentProject` port for the project and scopes its
queries to it; every repository read takes the project, so another project's data is never even
loaded. An item of another project answers 404, like one that does not exist. Pinned by
`tests/Items/Presentation/InboxShowsOneProjectTest`.

## Bounded contexts

| Context | What it owns | Status |
|---|---|---|
| Shared | The shared kernel: typed ids (`ProjectId`), the clock, domain exceptions, the three buses, `Secrets` (encryption and fingerprints with the installation's key), the health check, the `waited` filter | Built |
| Projects | The projects and which one the person is looking at | Built: add, list, choose |
| Items | Work items: their phase and turn, the Inbox | Built: open, Inbox, item header |
| Conversations | The messages of an item, drafts and studies attached to it | Built: messages, Lenny's answers, the thread on the item's page |
| Runs | What the roles did on an item: each turn, its actions, its tokens | Built: turns in the worker, followed live, resumed, the ledger; read-only |
| Providers | The AI providers: program and pinned version, credential, last reported limits | Built: Claude Code (console) |
| Instructions | The guides, rules and skills written in Lenny, global or per project | Built: write, list, remove (console) |
| Hosts | The work hosts and Lenny's Docker-only SSH access to them | Built: add, trust, check (console) |
| Environments | Each project's container on a work host: image, volumes, clone, setup | Built: configure, create, clone, setup and start (console) |
| Access | People, signing in with a password and an authenticator code, setup links, recovery codes | Built: invite, set up, sign in, sign out; roles planned |
| GitHub | The issue mirrored for each item | Planned |
| Settings | The screens and wizards that configure the above | Built: projects, hosts, providers, instructions, people (`docs/decisions/2026-11-27-setup-wizards.md`) |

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
`work.bus` for long work on a host (`Work` messages, queued with the `WorkQueue` port), routed to
the `work` transport in the database and done by the worker (`messenger:consume work`, the
`worker` service). The work bus has no transaction middleware: its handlers run for minutes and
save their progress as they go. Callers use the shared kernel's
`CommandBus`, `QueryBus` and `EventBus` ports, which unwrap Messenger's failure wrapper so a broken
rule arrives as the domain exception itself.

## Persistence

SQLite, one file per environment (`app/var/data/lenny_<env>.db`), in write-ahead-log mode with a
ten-second busy timeout (`Shared\Infrastructure\Doctrine\SqliteConcurrency`), so the app and the
worker read and write it at the same time. Tables are prefixed with their
context (`projects_project`, `items_item`). Ids are UUID v7 stored as 36-character text through a
column type per id (`project_id`, `item_id`). Times are `datetime_immutable` in UTC. Migrations in
`app/migrations/`, generated with `doctrine:migrations:diff` and tidied by hand.

## Interface

- **Server-rendered** Twig, no single-page app, no build step: the asset mapper serves Tabler
  (pinned in `app/importmap.php`), the theme, the components' stylesheets and the Stimulus
  controllers.
- **A desktop-like window** (`Window` component): navigation, list, main and facts panels side by
  side, each scrolling on its own; the navigation, list and facts minimize, remembered per browser
  for now and per account once people have accounts.
- **Light, dark or follow the system**, remembered the same way.
- **Tabler is the component kit; Lenny's look is its theme variables** (`assets/styles/theme.css`).
  Icons are Tabler's, inlined server-side by Symfony UX Icons. The typeface (Schibsted Grotesk,
  SIL Open Font License) is self-hosted: the app loads nothing from other hosts.
- **Components** are listed in `app/templates/components/README.md`.

## Security, now and planned

- Now: a "dev" badge on every page of a development installation, which may let people in with a
  password alone when its `.env.local` says `LENNY_DEV_PASSWORD_ONLY=1` (never outside `dev`).
  Every page but `/health`, `/sign-in` and a setup link needs a person signed in with a
  password and an authenticator code (Access context, `docs/decisions/2026-11-27-access.md`).
  Secrets at rest are encrypted with the installation's `LENNY_SECRETS_KEY`. Forms carry CSRF
  tokens. Lenny answers on sarge's private network over plain HTTP (its firewall accepts 8490).
- Planned: HTTPS, then passkeys, before Lenny is reachable from anywhere else; an approval is
  bound to one exact change (the commit's tree) and void if the change moves; everything an agent or
  Sentry wrote is shown escaped, and drafts render in a sealed frame on a separate address.
