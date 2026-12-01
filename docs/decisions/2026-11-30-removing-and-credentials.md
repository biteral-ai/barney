# Removing providers, hosts and projects; a calmer credential; no typed version

Decided by the owner, 2026-11-30, the same day as `2026-11-30-providers-from-the-project.md`.

## Removing

Each is a quiet red button at the foot of its page's details column (owner, 2026-12-01; it was at
the end of the page) that opens the shared confirmation dialog, saying what goes; confirming
removes it. None asks who the person is again (owner, 2026-12-01: removing a project asked for the
authenticator's code, as a restore does; a confirmation is enough). This is the owner's exception
to `2026-11-29-hardening.md`'s "Confirmed" for these three: a stolen session could remove a
project, and the backups made before keep it all.

- **A provider** is refused while a project uses it, naming those projects (switch them first). Its
  credential goes with it; its past turns and their cost stay in the ledger, under its key.
- **A host** is refused while a project's environment is on it. Barney forgets its address, its
  pinned key and its key pair; nothing on the machine changes. Its page shows the line to run as
  root there to take Barney's access away (the `authorized_keys` line the preparation script
  wrote, deleted). Docker, Sysbox and the unix user stay: they may serve something else.
- **A project**, in one transaction: `ProjectRemoving`, where any context refuses (a turn queued or
  running, a step running in its environment) before anything changes, then `ProjectRemoved`,
  where each context deletes what it holds (jobs and folders, conversations, turns, its own
  instructions, its environment), then the project. Its container, image, volumes (the clone and
  its setup) and network are removed from the host in the background; that work is queued in the
  same transaction, and a failure is kept in the `failed` transport. Backups made before keep it all.
  Its logo stays in the bucket for those backups.

## The credential

The field is not shown while the credential works. The page says how it stands in one line: its
kind and last four characters (kept apart when it is pasted, so showing them never decrypts it),
how many models the last check found and when. A folded "Replace" is there for rotating a key.

What Barney can tell apart is shown in the provider's own words:

- **refused** (401, or the check refused): the reason the provider gave, with the field and
  "Reconnect";
- **refused the turn for another lasting reason** (another 4xx but 429, from a turn: no credit
  left, no access), until a turn goes through;
- **a usage limit reached** (a subscription's five-hour or weekly window full, from the limits the
  turns report), with when it starts again; pasting a new token would not help.

## The program's version

It is no longer typed. Barney's adapters are written and tested against one release of each
program (`testedVersion()`); another could change the flags or the output they read. The version
shows as a fact; when Barney is updated to a newer tested release, the page offers "Update to X",
which pins exactly that release and rebuilds the built environments using the provider (those
busy keep the rebuild mark; their page offers the rebuild). The console command stays for recovery.
