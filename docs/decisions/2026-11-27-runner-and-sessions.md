# The runner, its connection, and what a session loads

Status: SUPERSEDED 2026-11-27, never built: the owner chose a container per project managed over
SSH, with no runner program (`2026-11-27-project-containers.md`). What it says about what a session
loads, by flags and per turn, still holds. Originally proposed 2026-11-27. Requirements from the owner (2026-11-27): the
runner starts the AI as a dedicated `lenny` unix user; the app reaches it over SSH even when both
are on the same machine; the instructions (markdown files, rules, skills, plugins) are configured
and edited in Lenny's Settings, as globals plus a set per project; each project names its
connection and its own files on top of the globals; setting up a host and a provider could be a
wizard, even installing the CLI.

## On the work host

- **The `lenny` user** (created on sarge 2026-11-27, uid 1001): no password, no sudo, no
  production keys or secrets. Its home holds only its Claude sign-in, its copy of the CLI, the
  runner, and its own clones of the projects under `~/work/<project>`. Whatever an agent does, it
  can reach nothing the user cannot.
- **The runner** is a small PHP 8.4 program (no framework) in Lenny's repository, `runner/`,
  installed in the `lenny` user's home. It knows nothing about Lenny's database; it does what one
  request says and reports what happened.
- **The connection**: the app logs in as `lenny@<host>` with a key Lenny generates and keeps in its
  data (never in git). The host's `authorized_keys` line is
  `restrict,command="<runner>"`: the key can start the runner and nothing else, with no shell, no
  forwarding. The host's own key is pinned on first contact. Same machine or another, it is the
  same path.
- **The protocol**: one SSH call per request. The request is one JSON document on stdin (`turn`,
  `status`, later `install`, `sign-in`, `clone`); the answer is JSON lines on stdout, streamed as
  they happen, ending with a `done` line.

## A turn

As the experiment settled (`2026-11-27-claude-conversations.md`): one process per turn, resumed by
the session id, stream-json, `--permission-prompt-tool stdio`.

- **Where**: the runner's clone of the project, brought up to date before the turn. For now turns
  only read, so the clone stays on the default branch; when building lands, each item gets its own
  worktree and branch, which is also how a stopped item keeps its half-done work.
- **What it loads, all by flags, per turn** (tested on sarge 2026-11-27 as `lenny`):
  - `--setting-sources project`: the repository's own `CLAUDE.md`, `.claude/` skills, rules and
    hooks apply, as they do for a person working there.
  - The `lenny` user's own `~/.claude` contributes the sign-in only: no user settings, no user
    `CLAUDE.md`, no plugins, no claude.ai connectors (`--strict-mcp-config`).
  - `--append-system-prompt-file`: Lenny's global instructions, then the project's, in that order.
  - `--plugin-dir` once per plugin in the set (global plus the project's), synced to the host; the
    skills written in Lenny's Settings travel as one generated plugin.
  - The files travel with the turn's request and are written to a folder for that turn, so two
    projects' turns at the same time never see each other's set.
- **Rules**: Claude's plugin format has no rules folder (a plugin's `rules/` was ignored in the
  test). A rule written in Lenny is markdown appended to the instructions, always in force.
  Rules scoped to some paths stay in the repository's own `.claude/rules/`.
- **Tools**: while an item is in discussion or proposal, the agent may only read and search
  (`Read`, `Grep`, `Glob`, `Skill`). Every approval request is answered by the runner from that
  policy; anything else is denied with "stop and ask the owner", which ends the turn with the
  question.
- **What comes back**: every event (text, tool use, approval asked and answered), the turn's
  tokens per model, the weekly limit, and the session id for the next turn.

## In the app

- **New contexts**: Hosts (connections, keys, the pinned host key), Providers (the provider per
  host, its version, its limits as last reported), Instructions (the global and per-project files:
  markdown, rules, skills, plugins), Conversations (an item's messages) and Runs (each turn, its
  events and tokens). Projects gain their host and their instructions set.
- **Turns run in the background**: a message the owner sends goes on an asynchronous Messenger
  transport (Doctrine, the same SQLite file); a worker consumes it, opens the SSH call and records
  the events as they arrive. The worker is a second service from the same image in `compose.yaml`
  (`messenger:consume`), started by the same `docker compose up`. This amends "one container" in
  `2026-11-27-stack.md` to "one image".

## The setup wizards (planned, the slice after this one)

- **New host**: Lenny makes the key and shows one command for the owner to run as root on the new
  host. It creates the `lenny` user, installs the runner and authorizes Lenny's key restricted to
  it. Lenny then connects, shows the host key to confirm, and checks the runner answers. Lenny is
  never given root on a host.
- **Provider**: the runner installs the CLI as the `lenny` user (Claude's installer needs no root)
  at a version Lenny shows and pins. For the sign-in, the runner starts the CLI's login, Lenny
  shows its link, and the owner pastes back the code. Whether the login can be relayed that way is
  still to try.
- **Project**: the owner gives the repository's address; the runner makes a read-only deploy key
  and Lenny shows it with the link to the repository's deploy-key page, then checks the clone.
  Once the GitHub App exists, the runner clones with the App's short-lived token and deploy keys
  go away.

## Split

- **This slice**: the runner (`turn`, `status`), the SSH connection, the five contexts with their
  data, console commands to configure a host, a project's host and the instructions, the
  conversation on an item's page, the ledger of tokens and the weekly limit in the rail.
- **Next slice**: the Settings screens and the three wizards.
