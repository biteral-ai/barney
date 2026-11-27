# Setting Lenny up: one command, then wizards

Decided by the owner, 2026-11-27: setting up Lenny the first time and adding work hosts,
providers and projects is automated as far as it can be, from Lenny's Settings.

## What is automated, and what stays a person's

| Setup | Lenny does | The person does |
|---|---|---|
| First install | `task install -- <email> "<name>"` starts Lenny and its worker, makes the installation's keys in `app/.env.local` (never replacing them), prepares the database, prints the setup link | Opens the link: password, authenticator app |
| A work host | Makes its key pair, writes the one script to run there, reads and shows the host's own key, trusts it on confirmation, checks Docker and Sysbox | Runs the script once as root; compares the fingerprint the script printed |
| A provider | Proposes the version it was last tested with, pins it with its release checksum | Creates a token (`claude setup-token`) and pastes it once |
| A project | Builds its environment, makes the deploy key and links to the page where it is added, clones, guesses the setup and start commands from the repository (Makefile targets, then a Compose file), runs the setup, all in the background with the page following live | Adds the deploy key on GitHub; confirms the commands |

Signing in to a provider and to GitHub stays with the person by design. The deploy-key step goes
away once Lenny has its GitHub App, which can clone with its own short-lived access.

## How

- **A worker** (`messenger:consume work`, the `worker` service, same image) does every step on a
  host. Steps go on a `work` bus with no one-transaction middleware, routed to a database
  transport (the same SQLite file, in write-ahead-log mode so the app and the worker never block
  each other). A step marks its environment busy before it is queued, so two never run at once; a
  step silent for fifteen minutes no longer blocks (its worker was stopped or died). Its output is
  kept on the environment, saved at most every two seconds.
- **Pages follow live** by asking for themselves again every two seconds and replacing the part
  that shows the step (`refresh_controller.js`), until the step ends. No websocket, no new service.
- **Settings** is one window: the sections in the list panel with each section's own list under
  them, the wizard or form in the main panel, help and facts in the third. Each section belongs to
  its own context's Presentation layer.

## Not yet

People's roles, removing hosts and projects, plugins as whole folders, previews, and the GitHub App.
