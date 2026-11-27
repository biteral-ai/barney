# Lenny, Claude working notes

## TL;DR

Lenny is the owner's interface to AI agents working on their projects: an Inbox of work items, a
conversation per item, proposals, decisions and approvals, and a ledger of every action and the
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
12. **`docs/architecture.md` is normative**; every decision that shapes Lenny gets a dated file in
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
| A work host | `task console -- lenny:hosts:add sarge Sarge 192.168.45.11` (prints what to run as root there), then `lenny:hosts:trust sarge`, `lenny:hosts:check sarge` |
| A project's environment | `lenny:environments:configure <project> sarge git@github.com:owner/repo.git --setup="make init"`, then `lenny:environments:create`, add the printed deploy key on GitHub, `lenny:environments:clone`, `lenny:environments:run <project> setup` |
| An AI provider | `lenny:providers:configure claude 2.1.289`, then `lenny:providers:credential claude` (paste a `claude setup-token` token), and `--provider=claude` on the environment |
| Instructions | `lenny:instructions:write <global|project> <guide|rule|skill> <name> [--description=...] < file.md` |
| Ask a project's agent | `lenny:runs:try <project> "<question>"` (reads only) |
| Sign in without the authenticator (development only) | `LENNY_DEV_PASSWORD_ONLY=1` in `app/.env.local`; ignored unless `APP_ENV=dev`; every page then shows the "dev" badge |
| Let someone in | `task console -- lenny:access:invite <email> "<name>"` prints a one-time setup link (one hour). The same for a lost phone or password: their old access stops at once |
| Everything that must pass | `task ci` |
| Console | `task console -- <command>` |
| Add a project / open an item | `task console -- lenny:projects:add litmind Litmind`, `task console -- lenny:items:open litmind "Title" --source=sentry` |

`app/.env.local` (never committed) holds this installation's `APP_SECRET` and `LENNY_SECRETS_KEY`;
losing the second makes every stored secret unreadable.

The `task` binary (taskfile.dev) is not installed on sarge yet; until it is, run the commands a
task lists with `docker exec lenny-app sh -c 'cd /app && ...'`.

## Deploying

Not deployed anywhere yet.

## Production access (exceptions to the global rule 1)

None. Until the owner opens something for this project and it is written here in their words,
its production is off limits, reads included.

## Gotchas

- **The worker runs code it loaded at start.** After changing PHP code or clearing the dev cache,
  restart it (`docker restart lenny-worker`; `task up` does it). It stops cleanly after the step
  it is doing (pcntl), at most ten minutes.
- **Settings is the way in** for hosts, providers, projects, instructions and people; the console
  commands stay for scripts and recovery.

- **A Twig component's content cannot define a page block.** A screen composes `<twig:Window>`,
  `<twig:Rail>` and `<twig:Window:Panel>` itself instead of extending a layout with blocks.
- **The SQLite file is `app/var/data/lenny_<env>.db`.** Tests build a fresh schema from the
  mappings for every test (`tests/Support/FreshDatabase`); `doctrine:schema:validate` in `task ci`
  keeps the migrations in step with the mappings.

## Pointers

- Architecture: `docs/architecture.md`
- Context notes: `docs/context-map.md`
- Decisions: `docs/decisions/`
- How a feature is added: `docs/adding-a-feature.md`
- Components: `app/templates/components/README.md`
- Memory: `.agent/memory/`; papercuts: `.agent/papercuts.md`
