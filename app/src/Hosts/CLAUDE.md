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
  `CheckHostCommand` (Docker answers and offers `sysbox-runc`), `FindHostQuery` (by key or id),
  `ListHostsQuery`, `ScanHostKeyQuery`. Ports `KeyPairs`, `HostKeyScanner`, and **`WorkHosts`, the
  one way anything in Barney acts on a host** (with `WorkHostStreams`): `docker($hostId,
  $arguments, ...)` runs one Docker command there, arguments as a list, never through a shell;
  `WorkHostStreams::open()` starts one that keeps writing (`docker stats`) and answers a
  `DockerStream` read without waiting (`ProcessDockerStream`, which drops what was read).
- **`Infrastructure/Ssh`**: `SshWorkHosts` runs `docker -H ssh://barney-host-<key> ...`. It writes,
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
- **Settings, Hosts** (`Presentation/Http/HostsController`): opens on its empty state; +
  (`/settings/new/hosts`) adds a host (its key made from its name, Shared's `KeyFromName`), then its page walks the
  steps: the script to run as root (`PreparationScript`, which ends by printing the host's own key
  fingerprint), the key the host answers with to compare and trust (scanned again on confirmation,
  so what is trusted is what was shown), the check.

## Gotchas

- The private key exists decrypted on disk under `app/var/ssh/keys/` while Barney runs, because
  ssh reads keys from files. It is inside the app's private data, never in git.
- Barney's app container reaches sarge at its LAN address (192.168.45.11), not `localhost`.

## Tests

`tests/Hosts/Domain/HostTest` (what the key may do, trust once, nothing smuggled into the SSH
settings) and `tests/Hosts/Infrastructure/UntrustedHostsAreNeverContactedTest`.
