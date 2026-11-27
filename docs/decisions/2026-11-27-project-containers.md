# A container per project, with the project's own Docker inside

Status: direction chosen by the owner 2026-11-27, proven by the test below; the design that builds
on it is not written yet. It replaces `2026-11-27-runner-and-sessions.md` (a runner program on the
work host), which was never built.

## The architecture (owner, 2026-11-27)

- Lenny runs as a container on its host.
- It connects over SSH to a work host (another machine or the same one) and manages Docker there.
  No program of Lenny's is installed on the work host.
- Each project is one container on the work host. It holds the project's clone, the AI provider's
  CLI, and its own Docker, in which the project's dev containers run exactly as on a developer's
  machine (`docker compose up`, the project's Makefile).
- Lenny starts the CLI inside that container for each turn and reads back what it did; dev
  servers running inside are reachable for the owner to look at.
- Claude is reached through its CLI, not the API: the subscription and its limits only exist
  there, and the instructions, skills, plugins and sessions Lenny manages are Claude Code features.
  The CLI also accepts an API key, so both ways of paying stay possible.

## What makes "Docker inside a container" sound

Plain Docker-in-Docker needs a privileged container, which removes the wall. The project
containers run under **Sysbox** (`sysbox-runc`), a runtime made for this: no privileged mode, root
in the container is an unprivileged id on the host, and the inner Docker gets real storage.
Docker sponsors it; support is best effort; its own description is "stronger isolation than
regular containers, weaker than VMs".

## The test on sarge, 2026-11-27

Debian 13, kernel 6.12, Docker 29.10 (containerd image store), Sysbox CE 0.7.2 (checksum verified).
Debian 13 is not in the installer's list of supported distributions; it installs on any kernel
from 5.5.

- **Installing without stopping anything**: the installer restarts Docker only to set `bip` and
  `default-address-pools`. With both already in `/etc/docker/daemon.json` (set to Docker's own
  defaults, so nothing changes), it only added the runtime and reloaded Docker; sarge's 38
  running containers kept running.
- **The project container**: an image of Debian with Docker, git and the Claude CLI (1.1 GB),
  started with `--runtime=sysbox-runc` on its own network (10.210.0.0/24). Not privileged; its
  root is host uid 231072; the inner Docker runs `overlayfs` on a host folder Sysbox provides.
- **A Compose project inside**: Lenny's own repository, `docker compose up --build` in 54 s
  (cold, images pulled), dependencies installed, migrated, healthy. Reachable from the work host
  at the project container's address (`http://10.210.0.2:8490`).
- **Speed, nested against directly on sarge** (median of 5): the test suite 1.00 s against
  0.75 s, PHPStan from a cold cache 2.9 s against 2.5 s. Part of the difference is the second
  `docker exec` hop.
- **Cost**: 1.5 GB for that project's inner image store (nothing is shared between projects),
  about 220 MB of memory for the project container with Lenny's stack up.
- **A turn from outside**: started detached in the project container as an unprivileged `agent`
  user, writing stream-json to a journal file; followed from outside with a line cursor while
  the starting shell was free. It read the repository, answered, and reported its tokens, the
  session id and the seven-day limit. The sign-in was passed as `CLAUDE_CODE_OAUTH_TOKEN` in the
  environment of that one process; nothing was written into the container.

## The big stack: litmind, 2026-11-27

Litmind's whole dev stack (26 containers: nginx, PHP and its workers, MariaDB with a 35 GB
database, Elasticsearch, two Redis, RabbitMQ, MinIO, the video services) ran inside one project
container from the project's own Compose file, unchanged, with sarge's working tree and a copy of
its data.

| | Nested | Directly on sarge |
|---|---|---|
| Home page (median of 12) | 0.117 s | 0.106 s |
| A listing page (median of 6) | 0.135 s | 0.101 s |
| Unit suite, 3,452 tests | 20.6 s (26.2 s the first, cold run) | 20.3 s |

- The site was reached from the work host by its own hostname at the project container's
  address (`curl --resolve litmind.es.devel:443:10.210.0.3`), certificates and site-by-hostname
  included.
- Building the three project images inside took about two minutes; copying the 35 GB database in
  took 4.5 minutes, the 5.5 GB of stored files 2 minutes.
- **Locked memory**: Elasticsearch asks for an unlimited memlock limit, which a container in a
  user namespace cannot raise ("error setting rlimit type 8"). The project container must be
  started with that limit already unlimited (`--ulimit memlock=-1:-1`); in the test it was raised
  from the host on the running container's Docker processes. A project container needs the
  limits its services ask for, set when Lenny creates it.
- **Disk**: the project container held 51 GB (images, the database, the stored files, the code).
  A project's data exists once per project container, on top of any other copy on the host.
- **What a fresh machine could not have done** (about litmind's dev setup, not about containers):
  `minio/minio` can no longer be pulled from Docker Hub, and `mariadb` is not pinned to a version;
  the test copied sarge's own images in. The project's makefile also calls `docker-compose`, the
  old command name, and runs its functional suite with a PHP on the host. A project container's
  image needs what the project's own tooling expects.
- One nested build of the PHP image failed in `pecl install` and passed when run again.
- **Removing a project container can fill the disk.** When a container stops or is removed, Sysbox
  copies the inner Docker's data from its own folder (`/var/lib/sysbox/docker/<id>`) back into
  the container's root filesystem before deleting it. Removing the litmind test container
  started copying its 51 GB onto a disk with 11 GB free: sarge's disk was full for about a
  minute (14:45 to 14:46 UTC) until the copy failed and Sysbox finished the removal. The dev
  stack stayed up; one Redis refused writes and Elasticsearch failed a health check during that
  minute, and both recovered by themselves. Lenny must give each project container a named
  volume at `/var/lib/docker`, which Sysbox then leaves alone, so that a project's data is
  never copied on stop and is removed only when Lenny removes that volume.

## Not proven yet

- The long-lived headless token (`claude setup-token`); the test used the short-lived access
  token of an existing sign-in.
- Rootless Docker under Sysbox. Sysbox ran with the root Docker, so whoever controls that Docker
  controls the work host: the work host should hold nothing else of value. Sarge holds the owner's
  production keys, so it is a place to test, not the work host to keep.
- A dedicated work-host VM on woody-leo: there is no memory for one today (62 GiB, about 5 GiB
  available, swap full; sarge's 42 GiB allowance is the room to take it from).

## Left on sarge by the test

Sysbox CE 0.7.2 (`sysbox`, `sysbox-mgr`, `sysbox-fs` services, a `sysbox` user, raised inotify,
keyring and pid limits), `/etc/docker/daemon.json` (Docker's default networks plus the
`sysbox-runc` runtime), the `lenny-projects` network, the `lenny-project:test` image, the
`lenny-proj-lenny` container (the litmind one and its 51 GB copy were removed the same day), the
`lenny` unix user with its Claude sign-in and its clone of
litmind-web, and `/root/lenny-sysbox-test/` (the package, the image's files, the list of
containers that were running).
