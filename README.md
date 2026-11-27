# Lenny

An interface to AI agents working on your projects: an Inbox of work items, a conversation per
item, proposals, decisions and approvals, and a record of every action and the tokens it cost.

Symfony 8.1, PHP 8.4 on FrankenPHP, SQLite, Tabler. One container.

## Run it

Requires Docker and [Task](https://taskfile.dev).

    cp .env.example .env        # set UID and GID to `id -u` and `id -g`
    task up                     # http://localhost:8490
    task console -- lenny:projects:add litmind Litmind

`task ci` runs every check. `CLAUDE.md` holds the rules, `docs/architecture.md` the design.
