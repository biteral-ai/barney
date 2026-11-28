# A bucket for files, and backups into it

Decided 2026-11-28 by the owner: Barney keeps its files (project logos, profile images) in an S3
or S3-compatible bucket configured from its own screens, backs its database and settings up into
the same bucket, and can be restored from such a backup. Barney may one day be installed by other
people on their own servers, so all of it is set up from the interface, never by editing files.

## What was decided

- **One bucket per installation, set in Settings, Storage**. The person first picks the service
  (Amazon S3, Cloudflare R2, Backblaze B2, another S3-compatible one; owner, same day), then fills
  only what that service needs: the region for AWS and B2, the account ID for R2, the address,
  region and addressing for another. Barney works out the rest of the address. A connected bucket
  opens on its own service with its form filled. Then the bucket, an optional folder inside it and
  the access keys. Saving
  checks the bucket first (writes, reads back and removes a small file); nothing is saved if it
  fails. The secret key is encrypted with the installation's key like every other secret.
- **Each kind of file in its own folder**: `project-logos/`, `profile-images/`, `backups/`.
- **Without a bucket, picture fields are greyed out** with a line saying a bucket is needed and a
  link to Settings, Storage.
- **Pictures** are taken as PNG, JPEG or WebP (5 MB, 8000 pixels at most), drawn again by Barney
  as a centred square WebP (logos 512 pixels, profile images 256), named after their owner and
  their content, and served by Barney behind sign-in. What a person uploads is never served as it
  came. A replaced or removed picture's file stays in the bucket: a backup may point at it.
- **Backups, from Settings, Backups**: the person picks the frequency (every hour, day or week)
  and keeps the last N or all of them; by default every day, the last 7 (owner). "Back up now" is
  always there. A backup is the whole database (every setting, project, job, conversation,
  person), copied consistently while Barney runs, in `backups/<date-time>/`.
- **Restoring** is a page of its own per backup that says in red, with the backup's time, that
  everything since is lost for good and there is no undo, and asks for the passphrase and the word
  `RESTORE` typed in capitals (owner: "warning the user very explicitly", "write something in an
  input to confirm"). While it restores Barney answers that it is being restored; afterwards
  everyone signs in again. Also `barney:backups:restore <backup>` for when the screens cannot be
  reached.

## The installation's key travels with the backup, sealed by a passphrase

Barney's secrets in the database are encrypted with `BARNEY_SECRETS_KEY` from `.env.local`. A
backup without that key restores a Barney whose authenticator secrets, provider tokens and bucket
key cannot be opened, which matters most on a new server after losing the old one. A backup with
the key in clear gives whoever reads the bucket every secret. So (chosen by me when the owner left
it open, said to the owner): the key goes into each backup sealed with a passphrase the person
sets in Settings, Backups (Argon2id, then secretbox). Barney never stores the passphrase, only the
sealed key, so it can back up on its own; restoring asks for it. Backing up on its own cannot be
switched on before a passphrase is set. A lost passphrase means older backups cannot be restored;
the screen says so.

## How

The `Storage` and `Backups` contexts (`app/src/Storage/CLAUDE.md`, `app/src/Backups/CLAUDE.md`).
The S3 client is async-aws/s3, configured only from the stored connection. Development runs a
MinIO bucket in Compose. The schedule is Symfony Scheduler, every five minutes on the quick
worker. Restoring swaps the SQLite file under a maintenance flag, migrates it, and restarts the
workers.

## For the installation wizard

When Barney gets a first-run wizard (today it is `task install` and a setup link), connecting the
bucket and setting the backups passphrase are steps of it, using these same commands.

## Not yet

Backing up the bucket's files themselves (the bucket's own versioning or replication does that
better), restoring a backup into a different bucket, removing pictures no backup or record points
at any more.
