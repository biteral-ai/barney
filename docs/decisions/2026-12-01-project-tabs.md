# A project's page in tabs: its dev environment, its exposed services, its AI provider

Decided by the owner, 2026-12-01, from an approved draft. Amends
`2026-11-30-providers-from-the-project.md` (the provider is switched in its own tab) and
`2026-11-27-building-on-project-containers.md` ("Previews": where the proxy listens).

## The page

Under the steps (Build, Deploy key, Set up, Ready) and their actions, three tabs, each a link to
the page with `?tab=` so a saved form comes back to its own tab: **Dev environment**, **Services
exposed** and **AI provider**, shown once the repository is cloned (from Set up on; owner,
2026-12-01: before that there is nothing in them to look at). Removing the project, like removing a
host or a provider, is a quiet red button at the foot of the details column; what goes for good is
said in its confirmation dialog.

## Dev environment

What the clone offers is read at each clone and fetch, by running a small script in it as the
agent: a Makefile (any name make reads), a Taskfile and a justfile (listed by `task` and `just`
themselves, so includes and parameters read as they mean), a Compose file, a package.json. Each
shows as found or not. Each way found suggests a setup, a start and a stop command, from the usual
names (`init`/`setup`/`install`/`bootstrap`, `start`/`up`/`run`/`dev`, `stop`/`down`) or, for
Compose, `up -d --build`, `up -d` and `stop`. A package.json is installed with the manager its
lock file names (npm; pnpm and yarn through corepack, only when it declares its `packageManager`:
Debian's corepack cannot fetch today's pnpm otherwise; nothing for Bun) and gives no start or stop:
its servers run in the foreground, and a start command must bring the services up and end.

The tab is a choice (owner, 2026-12-01): "Barney sets up, starts and stops the environment
with" one of the ways found (only those found, each with its file) or **Custom**, the one in use
marked until another is saved; the chosen one shows its three commands, which the owner adjusts
before saving. The first way with something to run fills them when none was given;
the owner's own are never replaced; a way no longer found leaves them as the owner's own. When the
chosen commands need a program the image lacks (npm, corepack), the tab offers to add its Debian
packages: the container is rebuilt, the clone and its setup kept. The image holds make, just
(Debian) and Task, a release pinned by its SHA-256 (Debian has none).

## Services exposed

The services found in the Compose file (each published TCP port, as `docker compose config`
normalises it, its variables left as written; one bound to the container's own loopback is shown
but cannot be exposed) and those the owner adds, each switched on or off. Found again at each
fetch, each keeps what the owner chose for it. "Add" keeps a new one; "Save and rebuild" applies
everything: the container is rebuilt, its clone and setup kept.

- **Without names**, a service is published on a port of the work host, the first free from
  20001 to 20999 among every project on that host, and keeps it while it stays exposed.
- **With names** (a site that picks by name), it is reached through the work host's proxy, one
  nginx container (`barney-proxy`, pinned by digest) that joins each project's network and reaches
  the container by name: over HTTPS by the name the browser sends, the connection passed on
  unopened so the site's own certificates keep working, or plain HTTP by the Host header. A name
  belongs to one service on the host (per HTTPS or HTTP). The owner points each name at the host.
- On sarge, 80 and 443 belong to the owner's own Litmind dev setup, so the proxy listens on
  **8443** and **8080**: a site opens as `https://litmind.es.devel:8443`. Caveat accepted: a site
  that writes absolute links without the port sends the browser back to 443.
- The proxy is written whole from every built environment on the host after each build, and
  before a project's container is removed (a network cannot go while the proxy is on it); with no
  name left it is removed. Checked on sarge with a TLS and an HTTP site: by name, unknown names
  404, the site's own certificate served.
