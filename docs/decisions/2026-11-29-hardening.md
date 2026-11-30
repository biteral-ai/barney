# Hardening after the first audit

Decided by the owner, 2026-11-29: the audit's six phases are built. What each settles:

- **Pages and logs.** Every answer carries a Content Security Policy with a per-request nonce
  (`Shared/Presentation/Http/ContentSecurityPolicy`, `SecurityHeadersListener`): scripts only from
  Barney or with the nonce, no frames, no plugins, forms only to Barney. Stylesheets are `<link>`s
  in `base.html.twig`, not imports in `app.js` (AssetMapper turns those into `data:` modules the
  policy blocks). Markdown never draws an image and never links to an unsafe address. A stranger
  never sees the debug error page. Logs redact tokens, passwords, codes and setup links, and the
  dev log rotates.
- **Who you are.** Signing in is throttled per address, per account and address, and per account,
  so changing address gives no more tries; an unknown account costs the same hash as a known one.
  Connecting or disconnecting storage, changing the backup passphrase (which needs the current
  one), restoring a backup and inviting someone ask for the password again (and the code when
  the second step is on), throttled (`Access:Confirm`).
- **Backups.** Format 2: libsodium secretstream in 64 KiB pieces, the key derived from the
  installation key, the backup's name and manifest bound to it, so a renamed, swapped or altered
  backup is refused. A restore migrates the copy first, closes work under way, and is rolled back
  if the file cannot be put in place. A backup runs as queued work, never in the request.
- **The agent's reach.** Every validation pattern is anchored to the true end (`D`). The message
  goes after `--` and session ids are checked for their program's shape. Each project's container
  has its own network and a process cap.
- **Turns.** No worker waits on a turn: `TurnStepper` takes a step and the work comes back after
  the delay it answers (`steps` transport, its own worker), so a worker that stops loses nothing.
  The program runs in its own process group, stopped as a group; reads are capped per step and per
  turn. Turns left open are failed every five minutes (`ExpireStaleTurns`). A provider switch or a
  rebuild waits while a turn runs, and a turn never starts on an environment that is being, or
  failed to be, rebuilt. Failed messages go to the `failed` transport.
- **Screens.** The refresh keeps what the person opened, scrolled and was told, pauses in hidden
  tabs, slows down when the page does not answer, and never stops silently. A refresh does not
  ask the host.

Left for the owner: the dev password-only switch for production, repository hooks seeing the
provider's credential, the agent being root in its container, and deleting the old dev log that
holds secrets from before the redaction.
