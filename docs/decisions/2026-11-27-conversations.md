# Conversations on items

Built 2026-11-27, following `2026-11-27-building-on-project-containers.md`.

- Writing on an item is how work on it starts: the item passes to Lenny and a turn is queued; the
  agent's answer joins the conversation and the item waits for its owner again. One turn at a time
  per item.
- A turn runs in the worker. The provider's program starts detached in the project's container,
  writing to a journal there; the worker reads the journal from a cursor kept in the database, so a
  restarted worker goes on where the last one stopped. Each action the agent takes becomes one line
  the item's page shows while it works.
- The agent remembers: each turn resumes the session the item's last finished turn left.
- The agent is briefed on the item before the owner's guidance, told it may only read for now, and
  told to end its reply with the question when it needs a decision. That is how work stops for the
  owner.
- Every turn is kept with its tokens per model, its time and what it did: the ledger. Each answer
  shows its tokens and seconds; the navigation shows each provider's weekly use with the mark where
  an even pace would be.
- An agent's text is Markdown rendered with its HTML escaped and only web and mail links kept.
- Fetching a project's repository moves its clone forward when that is a fast-forward, so the
  agent reads the latest commit (never uncommitted work, never another branch).
- For convenience in development, a development installation may sign people in with the password
  alone when its own `.env.local` asks (`LENNY_DEV_PASSWORD_ONLY=1`); a "dev" badge shows on every
  page of a development installation (owner, 2026-11-27).

Not yet: building (write tools, a branch per item, the diff for approval), stopping a running
turn from the page, drafts and studies attached to an item.
