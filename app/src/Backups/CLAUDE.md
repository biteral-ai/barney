# Backups

Copies of the installation's database, with its key protected by a passphrase, in the bucket's
`backups/` folder; and putting one back. Decision: `docs/decisions/2026-11-28-storage-and-backups.md`.

- **`Domain/Plan/BackupPlan`**: one per installation (id `installation`): on or off, the
  `Frequency` (hourly, daily, weekly), how many to keep (1 to 365, or null for all; by default
  daily, the last 7, off), the installation's key protected by the passphrase, and the last
  backup's start, outcome, report and name. It cannot be switched on before a passphrase is set.
  `isDue()`: on, and never run or a full interval since the last start; after a failure, an hour
  (so a broken bucket is not hammered, nor left a day behind).
- **A backup** (`BackupRun::run()`, answering a `BackupOutcome`, never throwing: the outcome is
  recorded on the plan; run outside any transaction, the plan saved before and after in short
  writes of its own, by `RunBackupWork` on the quick worker, queued by the schedule and by the
  screen's "Back up now", or by `barney:backups:run`) is a folder `backups/<YYYY-mm-dd-HHMMSS>/` (`Domain/BackupName`) holding
  `database.sqlite.gz` (a consistent copy made with `VACUUM INTO`, gzipped, then encrypted with a
  key derived from the installation's key and bound to the backup's name and manifest:
  `BackupCipher`, `SodiumBackupCipher`, libsodium's secret stream; format 2), `key.json` (the
  installation's `BARNEY_SECRETS_KEY` sealed with the passphrase: Argon2id, then secretbox;
  `SodiumKeyProtection`) and `manifest.json` (`BackupFiles::FORMAT`, the time, the schema version).
  Afterwards the oldest beyond the plan's count are removed. Files in the bucket are not copied:
  they stay where they are (`app/src/Storage/CLAUDE.md`, Gotchas).
- **The passphrase is never stored.** `SetBackupPassphraseCommand` (12 characters at least, typed
  twice) seals the current key with it and keeps only the sealed key. A passphrase in use is
  replaced only with it (`current`, checked by opening the sealed key: `WrongPassphrase`), after
  the person confirms who they are (Access' `ConfirmIdentityCommand`). Without the passphrase a
  backup's secrets (authenticator secrets, provider tokens, the bucket's own key) cannot be read.
- **The schedule**: `Infrastructure/Schedule/BackupsSchedule` sends `CheckBackupsDue` every five
  minutes on the `scheduler_backups` transport, consumed by the `worker-quick` service; a backup
  that is due is marked started and queued in one transaction, so it is never queued twice.
- **Restoring** (`Application/RestoreBackup`, called directly, not through the command bus,
  whose transaction is on the very database being replaced): refuses unless the confirmation is
  exactly `RESTORE`; reads the manifest; opens the key with the passphrase (`WrongPassphrase`), then
  the database with that key (`BackupDamaged` when it was changed, cut short, or moved from another
  backup; a manifest naming any other form than the encrypted one is refused the same way, so the
  bucket can never switch the check off; at most
  `BackupFiles::MAX_DATABASE_BYTES` once decompressed, and the key file's Argon2id settings must
  be within libsodium's bounds);
  checks the copy (`integrity_check`, Barney's tables present), empties its queue and closes the
  work it had under way (its open turns failed, no environment busy), and runs the migrations on
  it (one that fails changes nothing); then turns maintenance on (every page answers 503,
  `Shared`'s `MaintenanceMode`), writes the key into `.env.local` if it differs, swaps the database
  file (the key is put back if it cannot), stops the workers so they start again on the restored
  database, and turns maintenance off. Afterwards everyone signs in
  again.
- **Ports**: `Database` (snapshot, prepare, replace, discard, schema version; `SqliteDatabase`),
  `InstallationKey` (`EnvFileInstallationKey`: rewrites the `BARNEY_SECRETS_KEY` line of
  `app/.env.local` atomically, mode 0600), `KeyProtection`, `Maintenance` (`FileMaintenance`:
  the flag file and stopping the workers).
- **`Presentation`**: Settings, Backups (`/settings/backups`, actions `passphrase`, `plan`, `now`;
  CSRF id `settings.backups`), the restore page (`/settings/backups/{name}/restore`), and
  `barney:backups:run`, `barney:backups:restore <backup>` (asks for the passphrase and the word).
- Table `backups_plan`.

## Gotchas

- **A restored database carries the plan as it was when the backup started**: no last backup, so
  the next tick backs up straight away. That is wanted: the restored state gets its own backup.
- **The KDF parameters are stored in each `key.json`**, so they can be raised later without
  breaking older backups.
- Pinned by `tests/Backups/BackupPlanTest` and `tests/Backups/BackupAndRestoreTest` (the swap is
  done by stand-ins there; a real restore is checked by hand on the dev installation).
