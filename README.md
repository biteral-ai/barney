# Barney

A Biteral project.

An interface to AI agents working on your projects: the jobs of each project, a conversation per
job, proposals, decisions and approvals, and a record of every action and the tokens it cost.

Symfony 8.1, PHP 8.4 on FrankenPHP, SQLite, Tabler. One container.

## Run it

Requires Docker and [Task](https://taskfile.dev).

    cp .env.example .env        # set UID and GID to `id -u` and `id -g`
    task install -- you@example.com "Your Name"

That starts Barney and its worker, makes this installation's keys, prepares the database and prints
your setup link. Open it, choose a password, add your authenticator app, sign in at
http://localhost:8490, and add a work host, an AI provider and your first project from Settings.

Files and backups go to an S3 or S3-compatible bucket, connected in Settings, Storage; then set
a passphrase and a schedule in Settings, Backups. In development, Compose runs a RustFS bucket
(endpoint `http://storage:9000`, bucket `barney`, keys `barney-dev` / `barney-dev-storage`,
path-style addresses).

`task ci` runs every check. `CLAUDE.md` holds the rules, `docs/architecture.md` the design.
