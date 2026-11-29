# Adding an AI provider is a wizard

Decided by the owner, 2026-11-29: setting up an AI provider on the projects' environments is a
wizard in Settings, Providers, that runs what is needed and asks only for the name and the key.
Built from the draft the owner approved the same day.

## The steps

1. **The kind.** + shows every kind of provider as a wide banner with its logo, filled in the
   quiet grey, and one line on what it takes ("Add a new provider using Claude, with a
   subscription or an API key."). Every kind can be added again: one provider per account, so
   nothing is greyed out and there is no "all added" state. No step list yet: the steps belong to
   the kind chosen.
2. **Name and key.** The name, the kind's name by default; the credential, of a kind the program
   takes, with the command that prints a Claude subscription token (`claude setup-token`, run by the
   owner: Barney does not run it) or a link to the page where the API key is made (the Claude
   Console, Google AI Studio). Barney pins the version it was last tested with and the program's
   default model, and makes the provider's key from its name (`claude`, then `claude-2`).
3. **Projects.** "Choose the projects that will use this provider." Each project with an
   environment, with what it uses now ("Uses Claude now, will be rebuilt with Gemini", "No AI
   provider configured yet"). Install switches the ticked ones; Skip ends at the provider's page.
4. **Check.** Each switched environment is rebuilt on its host, the page following it; then the
   provider answers one short question in the first of them, and the page shows the answer and its
   tokens, or the reason it failed with a field for another key.

## What it changed underneath

- A provider has a name besides its key.
- Switching an environment's provider keeps the stage it reached: only the container is rebuilt,
  its volumes (the clone, its setup, the inner Docker) are kept. Changing the host, packages or
  limits still starts the environment again.
- A turn may check a provider, for no job, in the ledger like any other; the work queue can delay
  a piece of work, which is how the check waits for the rebuild.
- A Settings section opens on its empty state (`2026-11-29-settings-open-empty.md`); the provider's
  logo shows in the list and in its page's heading.
