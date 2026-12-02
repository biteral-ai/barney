# What the review of 2026-12-01 fixed, and what it left

The whole code was read for security, bugs and cleanness on 2026-12-01
(`litmind-web/app/public/barney-review-plan/`, a draft). The reliability of steps and turns is in
`2026-12-01-steps-followed.md`. This is the rest.

## Fixed

- **A project never takes the name of one of Barney's own containers.** `barney-<key>` is a
  project's container; a repository called `proxy` (or `app`, `worker`...) would have built over
  the host's proxy, or over Barney itself where it shares the machine. Those keys are reserved
  (`Environment::RESERVED_KEYS`; a project added from the page gets another key), and the proxy's
  upkeep touches only a container carrying its label (`DockerHostProxy::LABEL`).
- **A restore reads only the encrypted form.** A manifest saying "format 1" switched the check of
  the database off; whoever could write to the bucket could have had a database of their making
  restored. The unencrypted form is no longer read at all. (Binding the key file to its backup,
  and a context per sealed field, were considered: with the database always authenticated and
  bound to its name, neither adds anything.)
- **A code works once** (`UsedCodes`): the one typed to sign in confirms nothing afterwards, and a
  code that confirmed one action confirms no other.
- **The logs hide every field that carries a secret** (`RedactSecretsProcessor`: `confirm_code`,
  `_auth_code`, the passphrase fields, which are now named so that they match).
- **A removed host's key leaves the disk** (`HostFiles::forget`).
- **A project's container can be given a memory and a processor limit** (`memory=8g`, `cpus=4`
  among its limits). No default: what a project may take is the owner's to say.
- **A step's output no longer grows in the worker's memory** (`steps-followed`).

## Left, each the owner's call

- **The provider's credential in the container.** A repository's own code can read it (Claude
  Code loads the repository's settings and hooks). The fix is a relay of Barney's own that holds
  the credential and gives each turn a token of its own; until it exists, only the owner's own
  repositories should be projects. Not built on 2026-12-01, on purpose: where the relay runs (it
  must be reachable from every project's container and from nothing else) is a choice to make
  with the owner, and it can only be proven with a real turn on the owner's own credential.
  Switching hooks off alone would look like the fix and not be it: any process of the project
  reads the credential from the running program.
- **This installation's work host is sarge**, which holds other projects' production access. A
  work host should hold nothing but projects.
- **Services published by port listen on every interface of the host.** Wants a setting per host
  (which address to publish on): the address Barney reaches a host by is not always one the host
  has (a machine behind NAT), so it cannot be guessed.
- **Plain HTTP.** Barney is to be served over HTTPS before real credentials live in it.

## Left, to do next (none needs a decision)

- **SQLite write transactions.** A command that reads and then writes fails at once when a worker
  committed in between (the busy timeout does not apply to that case). To reproduce first, then
  begin write transactions as such, and give the aggregates two requests can race on a version.
- **A rebuild accepted in the second a turn is starting** removes the container under it: the
  turn should be saved as starting, and counted, before its program is started.
- **The host wizard's refresh** scans the machine's key and probes its Docker inside the request;
  it should read what the quick worker recorded, as a host's check does.
- **A rebuild stops the project's services** and nothing starts them again.
- **No way out** of a repository's server that changed its key (the key is read only when none is
  trusted), nor of a clone cut halfway (nothing removes it), nor, from the console, of an
  environment moved to another repository or host (the old clone, the old host's container).
- **`Environment`** still holds too much in one class: its step, its services and its private
  files would each read better as a value object of their own.
