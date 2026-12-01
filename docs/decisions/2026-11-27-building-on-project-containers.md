# Building Lenny on project containers: the design

Status: PROPOSED 2026-11-27, waiting for the owner. It builds on what
`2026-11-27-project-containers.md` proved and on `2026-11-27-claude-conversations.md`. Each
statement marked "to verify" has not been tried yet and is checked first in its slice.

## The pieces and where they live

| Piece | Where |
|---|---|
| The app, its database, its worker | Lenny's host: one image, two services (web, worker) |
| Hosts' SSH keys, the provider's credential, projects' secret files | Lenny's database, encrypted at rest |
| Instructions, skills, plugins, every setting | Lenny's database |
| Project containers, their clones, inner Docker data, dev servers | The work host |
| The record: messages, turns, events, tokens, limits | Lenny's database |

Nothing of Lenny's is installed on the work host. Everything Lenny does there is a Docker command
sent over SSH.

## The work host

- Needs: Docker, Sysbox, and a unix user (`lenny`) allowed to use Docker, whose `authorized_keys`
  holds Lenny's public key as `restrict,command="docker system dial-stdio"`: the key can talk to
  Docker and do nothing else, with no shell (to verify: that Docker's SSH transport works through
  this forced command). Verified 2026-11-27: Docker answers through it in about 55 ms per
  command over a shared connection, and the key runs nothing else.
- Using that Docker equals root on the host. So a work host should hold nothing but projects: no
  production keys, no other secrets. The owner's own work host, sarge, is a decided exception
  (see the decisions at the end). The new-host wizard's one root command installs Docker and
  Sysbox, creates the user and authorizes the key; after that Lenny needs no root.
- The same path is used when the app and the work host are one machine.

## How the app reaches it

- The app image gains the OpenSSH client and the Docker command-line client. A host's private key
  and its pinned host key are written from the database to the app's private data folder when
  needed; connections are shared (`ControlMaster`) so frequent short commands are cheap.
- In the code this is one port, `WorkHost` (Hosts context), with one adapter that runs
  `docker -H ssh://lenny@host ...`. No other code knows about SSH or Docker.

## A project's environment

One container per project, `lenny-<project key>`, started with `--runtime=sysbox-runc`, restarted
by Docker unless stopped, on the work host's `lenny-projects` network, with the limits its
services ask for (set at creation: a container cannot raise them from inside).

Three named volumes, so that replacing the container (a new image, new limits) loses nothing:

| Volume | Mounted at | Holds |
|---|---|---|
| `lenny-<key>-docker` | `/var/lib/docker` | The project's inner Docker: images, its services' data. Sysbox leaves a mounted volume alone, so nothing is copied on stop (verified 2026-11-27: a
  volume there survives stop, restart and removal, and is never copied) |
| `lenny-<key>-work` | `/work` | The clone of the repository |
| `lenny-<key>-home` | `/home/agent` | The agent user's home: the provider's session files (a conversation resumes from them), the repository's deploy key |

**The image.** Lenny ships a base (`docker/project/` in this repository): Debian, Docker with
Compose and the old `docker-compose` name, git, make, and the provider's CLI at a pinned version.
A project's environment adds what its own tooling expects, as settings: extra packages, limits,
a setup command run once after cloning (`make init`), a start command (`make start`). Lenny builds
the project's image on the work host from the base plus those additions.

**The repository.** Lenny creates a read-only deploy key in the home volume and shows the public
half with the link to the repository's deploy-key page; the clone is checked before the
environment is marked ready. Agents never hold a key that can push: pushing is Lenny's, after
approval, in the building slice.

**Secret files.** A project's untracked files (litmind's `app/.env`) are kept in Lenny, encrypted,
each with the path it is written to in the clone. The agent can read them, so they must be
development secrets only; the Settings screen says so.

**Dev data** (a database snapshot) is the owner's to load, through the setup command or by hand.
Lenny does not copy data between machines.

## The provider

- Settings hold, per provider, how it is paid for and its credential: for Claude, a long-lived
  subscription token (`claude setup-token`) or an API key. Verified 2026-11-27: a setup-token
  token runs a turn in a project container and the weekly limit comes back with it.
- The credential is given to one process per turn, in its environment. It is never written into
  a container, an image or a volume.
- The agent can read its own credential while it runs. This is accepted for now and stated in
  Settings; restricting where project containers can connect is a later hardening.
- Another provider is another adapter behind the same port (`AgentProvider`): build the command
  for a turn, read its events, name its limits.

## A turn

1. The owner writes in an item's conversation. The item's turn passes to Lenny and a turn is
   queued. A project runs one turn at a time; different projects run side by side.
2. The worker prepares `/lenny/turns/<turn id>/` in the project container, owned by root: the
   owner's message, the instructions file (Lenny's globals, then the project's), the generated
   plugin holding Lenny's skills, and the other plugins in the project's set.
3. It starts the provider detached (`docker exec -d`): a root shell opens the journal file for
   appending and runs the CLI as the unprivileged `agent` user, in `/work/<clone>`, with
   `--resume <session id>` after the first turn, stream-json output, `--setting-sources project`,
   `--strict-mcp-config`, the instructions and plugins by flags, and the tools the item's phase
   allows with `--permission-mode dontAsk`. The agent can write its own output and nothing else
   in that folder.
4. The worker follows the journal with a byte cursor (`tail -c +N` through `docker exec`), about
   once a second while a turn runs, and stores each event. An `exit` file ends the turn. A dropped
   connection or an app restart loses nothing: the cursor is in the database.
5. When the turn ends, its tokens per model and the provider's limits are recorded, the reply
   joins the conversation, and the item's turn passes back to the owner.
6. Stopping a turn kills its process group in the container. A turn with no process and no `exit`
   file (the host restarted) is marked interrupted.

**What a phase allows.** Discussion and proposal: read and search only (`Read`, `Grep`, `Glob`,
`Skill`). Building, in its own slice: every tool, since the container is the wall. The agent is
told, in Lenny's own instructions, to end its reply with the question when it needs a decision;
that is how work stops for the owner.

## In the app

New bounded contexts, each with its four layers and its note:

| Context | Owns |
|---|---|
| Access | People, login with a second factor, sessions |
| Hosts | Work hosts: address, key pair, pinned host key, what was last seen there |
| Environments | A project's container: repository, image additions, limits, commands, secret files, state |
| Providers | Providers, their credential and pinned version, limits as last reported |
| Instructions | Markdown, rules and skills, global or per project; plugins and where they come from |
| Conversations | An item's messages |
| Runs | Turns, their events, cursor, tokens |
| Settings | The screens and wizards over the contexts above |

- **The worker** is a second service from the same image (`messenger:consume` plus the loop that
  follows running turns). This amends "one container" in `2026-11-27-stack.md` to "one image".
- **Live pages**: the item's page updates through Mercure, which FrankenPHP already includes.
- **Secrets at rest** are encrypted with a key from Lenny's environment, never stored beside them.

## Previews (built 2026-12-01 as "Services exposed": `2026-12-01-project-tabs.md`; the proxy on 8443 and 8080)

A project declares what can be looked at: a name, a port in its container, and the hostnames it
answers to if it chooses sites by hostname. Lenny publishes plain ports on the work host from a
reserved range. For hostname-based projects one small proxy container on the work host listens on
443 and routes by the requested name to the right project container without opening the traffic,
so the project's own certificates keep working; the owner points those names at the work host.

## Order of building

1. **Access**: login with a second factor. Lenny answers on the private network without one
   today; before it can start agents and spend tokens, it needs a door.
2. **Hosts and Environments**: connect to a work host, create a project's container, clone, set
   up. Console commands first.
3. **Providers and Instructions**: the credential, the files, and how they reach a turn.
4. **Conversations and Runs**: the conversation on the item's page, turns, the ledger, the weekly
   limit in the rail.
5. **Settings**: the screens and the three wizards (host, provider, project).
6. **Previews.**
7. **Building**: write tools, a branch per item, the diff for approval, the push, GitHub.

## Decisions the owner has to make

- **The work host is sarge, permanently** (owner, 2026-11-27). Sarge also holds the owner's
  production keys, and using its Docker equals root on it, so whoever controls Lenny, or its key
  for sarge, can reach them. The owner accepts this. It makes Lenny's own door (login with a
  second factor) and the key's safekeeping the protection that matters, and it is why agents run
  as an unprivileged user inside Sysbox containers and never get the host's Docker. A work host
  stays a setting, so another machine can be added later without changing the design.
- **Login first**, as ordered above, or keep building on the private network without it.
