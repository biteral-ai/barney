# More kinds of project

2026-12-01. Owner: "our intention is to make Barney work as seamlessly as possible with as many
development environments as possible, all starting from the project's assigned repository".

## Decided

- **More ways found in a clone** (`RepositoryProbe`, `ProjectSetup::KINDS`), in the order the
  project's own way wins: a Makefile, a Taskfile, a justfile; **its own scripts** (`bin/setup`,
  `script/setup`, `script/bootstrap` to set up; `bin/dev`, `script/server`, `bin/server` to
  start); **a dev container's description** (`devcontainer.json`: what it runs once the container
  is made sets the project up, what it runs at each start starts it; read, not run: Barney's
  container is not the one it describes); a Compose file; then **each language's own install**, by
  the lock file beside its manifest: npm, pnpm or yarn; Composer; uv, Poetry, pipenv, or pip in a
  `.venv`; Bundler; Go modules; Cargo; Maven or Gradle (their wrappers first); Mix.
- **The program a way needs is told before it runs**, whatever the way: the look asks which
  programs the chosen commands call that the image lacks, and the project's page offers the
  Debian packages that bring them, with a rebuild (`2026-12-01-saying-why.md`).
- **A start command may keep running.** It is started detached, in a process group of its own,
  and watched for thirty seconds: ended by then, it brought the services up (or failed, with what
  it printed); still running, it is a server in the foreground and the start worked. What it
  prints goes on in `/tmp/barney-start/log` of the container. Stopping runs the stop command, if
  any, and ends what the start left running; a project with a start command and no stop command
  can be stopped. (Before, a start command had to end, and one that did not was cut after ten
  minutes and reported as failed.)
- **More of what a Compose file needs is found**: the files of its `secrets` and `configs`, and a
  single file mounted into a service whose name is one a repository leaves out (missing, Docker
  would make a folder in its place).

## Not built

- Exact runtimes (`mise`, from `.tool-versions`, `.nvmrc`, `.python-version`...): the project
  image would hold a pinned `mise` as it holds Task; today the language comes from Debian's
  packages, at Debian's version.
- Submodules in other private repositories (each needs a deploy key of its own) and Git LFS.
- Variables and registry logins kept per project; private files in the agent's home.
- The output of a server kept running, followed live in the terminal logs.

Pinned by `RepositoryProbeTest`, `CreatingAnEnvironmentTest`. Checked on sarge: a start that ends,
one that fails, a server kept running then stopped, nothing left behind.
