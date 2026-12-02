# Hosts

The work hosts: machines whose Docker Barney drives over SSH to run the projects' environments.
Design: `docs/decisions/2026-11-27-building-on-project-containers.md`.

## The model

- **`Domain/Host/Host`**: key (`sarge`, never changes), name, address, port, unix user, Barney's key
  pair for it (private half encrypted with the shared kernel's `Secrets`), the host's own SSH key
  once trusted (with its fingerprint), and the last check.
- **What Barney's key may do**: `authorizedKeysLine()` is
  `restrict,command="docker system dial-stdio" <key> barney@<host>`. Whatever the client asks,
  sshd runs Docker's stdio bridge: no shell, no forwarding. Using a host's Docker still equals root
  on it, which is why a work host should hold nothing but projects (sarge is the owner's decided
  exception).
- **Trust**: `pinHostKey()` works once. Barney never connects to a host whose key is not pinned and
  never replaces a pinned key: a machine answering with another key is refused by SSH itself.

## Where things are

- **`Application`**: `AddHostCommand` (makes the key pair), `TrustHostKeyCommand`,
  `CheckHostCommand` (Docker answers and offers `sysbox-runc`; synchronous, for the console),
  `QueueHostCheckCommand` (the page's: marks `checkingSince` and queues `CheckHostWork` on the
  quick worker, which runs `CheckHostCommand`; a check that breaks still records a result, so the
  page following it never waits forever; `tests/Hosts/Presentation/CheckingAHostTest`),
  `FindHostQuery` (by key or id),
  `ListHostsQuery`, `ScanHostKeyQuery`. Ports `KeyPairs`, `HostKeyScanner`, and **`WorkHosts`, the
  one way anything in Barney acts on a host** (with `WorkHostStreams`): `docker($hostId,
  $arguments, ...)` runs one Docker command there, arguments as a list, never through a shell;
  `WorkHostStreams::open()` starts one that keeps writing (`docker stats`) and answers a
  `DockerStream` read without waiting (`ProcessDockerStream`, which drops what was read).
- **`Infrastructure/Ssh`**: `SshWorkHosts` runs `docker -H ssh://barney-host-<key> ...`;
  `SshHostProbe` runs `docker -H ssh://barney-probe-<key> ...` for a host not trusted yet, its own
  block knowing only the key just scanned, no shared connection. `SshHostFiles` writes,
  from the database, under `app/var/ssh/` (mode 0700): the decrypted private key, a known_hosts
  holding only the pinned key, and a `Host barney-host-<key>` block (strict host key checking, one
  shared connection kept a minute: about 50 ms per command). The image's
  `/etc/ssh/ssh_config.d/barney.conf` includes `/app/var/ssh/hosts/*.conf`. The folder can be
  deleted at any time; it is rewritten on the next command. `OpenSshKeyPairs` and
  `OpenSshHostKeyScanner` use OpenSSH's own tools.
- **`Presentation/Console`**: `barney:hosts:add <key> <name> <address> [--port] [--user]` (prints
  the lines to run as root on the host), `barney:hosts:trust <key> [--fingerprint=]`,
  `barney:hosts:check <key>`, `barney:hosts:list`.
- Table `hosts_host`. Environments use this context through `WorkHosts` and `FindHostQuery`.
- **A host's picture** (`SetHostImageCommand`, `RemoveHostImageCommand`, as a project's logo):
  drawn again square as WebP into the bucket's `host-images` folder, named after the host and its
  content; the files before stay for the backups. Uploaded on its page (`Hosts:ImageField`,
  `HostImageController`), shown as a rounded square beside its name: the hosts list and the
  dashboard's map. `HostView::$image`.
- **Removing** (`RemoveHostCommand`, the host page's last section, behind the confirm dialog):
  refused while a project's environment is on it (`HostUsers` port, answered by Environments;
  `HostInUse` names them); Barney forgets the host, its pinned key and its key pair, and deletes
  what it wrote on its own disk to reach it (`HostFiles::forget`: the private key, opened); its
  picture stays in the bucket. Nothing on the machine changes: the section shows the line to run there as
  root to take the access away (`PreparationScript::revoke()`: the `authorized_keys` line
  deleted). Pinned by `tests/Settings/RemovingTest`.
- **Settings, Hosts** (`Presentation/Http/HostsController`): opens on its empty state; +
  (`/settings/new/hosts`) adds a host (its key made from its name, Shared's `KeyFromName`), then its page walks the
  steps: one short line to run as root (`PreparationScript`: `curl ... | bash -s <user> <key>`,
  piping `app/scripts/prepare-host.sh` from the repository's main branch on GitHub, unchecked by
  the owner's choice (2026-11-30): whoever can push to `main` decides what new hosts run as root.
  The script, on Debian or Ubuntu on x86-64, installs what is missing, Docker Engine from Docker's
  apt repository and Sysbox from its pinned GitHub release with the published SHA-256 checked,
  then the user and Barney's key, restricted to `docker system dial-stdio` as
  `Host::authorizedKeysLine()` is; it refuses other systems saying why, and ends by printing the
  host's own key fingerprint; tried in Debian 13 and Ubuntu 24.04 containers), then the page follows the script (`HostPreparationQuery`, refreshing every three seconds): it
  scans the machine's key and asks its Docker for Sysbox with Barney's key, trusting that scanned
  key for this one question only (`HostProbe`, `SshHostProbe`, its own SSH block); once Docker
  answers with Sysbox it stops and shows the machine's key fingerprint and "Continue", which
  trusts that key (scanned again, so what is trusted is what was shown) and checks the host.

## Gotchas

- **A Mac is refused, on purpose** (owner, 2026-11-30): Sysbox needs a Linux kernel, and running
  projects without it would mean privileged containers. A Mac serves only through a Linux virtual
  machine the owner makes and adds as the host; the script does not make one.
- **The repository must stay public**: a new host downloads `app/scripts/prepare-host.sh` from GitHub
  with no login, and every installation's line runs what `main` holds then: keep the script's
  arguments (user, bare key) compatible with older installations.
- **Sysbox is pinned** (`SYSBOX_VERSION`, `SYSBOX_SHA256` in `app/scripts/prepare-host.sh`, from the
  release's own asset digest). A newer Sysbox is a deliberate change of both, after trying it on a host.

- The private key exists decrypted on disk under `app/var/ssh/keys/` while the host is one of
  Barney's, because ssh reads keys from files. It is inside the app's private data, never in git,
  and deleted when the host is removed.
- The SSH client's shared connection (`ControlPath`) is in each container's own `/tmp`: Barney's
  services share the folder of keys, and a connection one of them opened would be cut for the
  others when it restarts.
- `WorkHosts::docker()` answers a result also at its time limit (`DockerResult::$timedOut`) and
  when its follower cut it (`$goesOn`, `$stopped`); a followed command keeps only the end of what
  it printed. Cutting ends the client: what it started on the host is the caller's to end.
- Trusting a host's key asks who the person is (`Access:Confirm`): Barney's key for it, and the
  projects' private files, go to the machine trusted.
- Barney's app container reaches sarge at its LAN address (192.168.45.11), not `localhost`.

## Tests

`tests/Hosts/Domain/HostTest` (what the key may do, trust once, nothing smuggled into the SSH
settings) and `tests/Hosts/Infrastructure/UntrustedHostsAreNeverContactedTest`.
