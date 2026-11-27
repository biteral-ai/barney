# Lenny

An interface to AI agents working on your projects: an Inbox of work items, a conversation per
item, proposals, decisions and approvals, and a record of every action and the tokens it cost.

Symfony 8.1, PHP 8.4 on FrankenPHP, SQLite, Tabler. One container.

## Run it

Requires Docker and [Task](https://taskfile.dev).

    cp .env.example .env        # set UID and GID to `id -u` and `id -g`
    task up
    # app/.env.local: APP_SECRET and LENNY_SECRETS_KEY, each from
    #   php -r "echo base64_encode(random_bytes(32));"
    task console -- lenny:access:invite you@example.com "Your Name"   # open the link it prints
    task console -- lenny:projects:add litmind Litmind

Then sign in at http://localhost:8490 with your password and your authenticator app.

`task ci` runs every check. `CLAUDE.md` holds the rules, `docs/architecture.md` the design.
