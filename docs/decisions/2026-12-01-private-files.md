# Private files: what a project needs that its repository does not hold

Asked by the owner, 2026-12-01, after Litmind's setup failed in Barney with "env file
/work/litmind-web/app/.env not found": a project's dev setup often needs a file kept out of git
(an `.env` of secrets). Barney should find such files by itself, tell the owner the project needs
them, and keep them for the project ("implement the private files section").

## What was decided

- **Found, not guessed.** At each clone or fetch Barney reads what the clone says it needs: the
  files its Compose file reads (`env_file`, unless marked `required: false`), and the files a
  template in the repository stands for (`app/.env.example` for `app/.env`, also `.sample`). A
  file the repository tracks is not needed; one the clone already holds that Barney does not keep
  is the project's own making (a setup that copies its template), not needed either. Only those
  Compose reads are required: missing, the project's page warns by its step. Those with only a
  template are listed as missing, quietly.
- **Private files**, a section of the Dev environment tab: each needed file and each file kept,
  with why it is needed (read by which Compose file, which template) and when it was saved;
  "Add a file" for any other path. A file's contents are sealed with Barney's `Secrets` (as every
  secret it stores), at most 64 KB each and twenty per project, and never shown again: replacing
  one asks who the person is (the authenticator's code), as replacing a secret does; removing one
  asks for confirmation only, like removing a project.
- **Put in the clone at each step**: after each clone or fetch, and before each setup, start and
  stop; saving one takes effect at the next step. Its contents travel on the command's standard
  input only, never a command line. Each one is listed in a block of Barney's own in the clone's
  `.git/info/exclude`, so git never sees it and no agent can commit it; one removed is deleted
  from the clone at the next step. A path is relative, inside the clone, never inside `.git`
  (checked when saved and again in the container, where a link could lead elsewhere), and never
  over a file the repository tracks.
- **Readable as any file of the clone** (`644`, the agent's): the project's own services must read
  their `.env`, as on a developer's machine. The agents working in that clone can read it too;
  what goes in a private file is what a developer of the project may see.
