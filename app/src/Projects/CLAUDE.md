# Projects

The projects Barney works on, and which one the person is looking at. Everything else in Barney
belongs to one project (`docs/decisions/2026-11-27-one-project-at-a-time.md`).

- **`Domain/Project/Project`**: id, key, name, creation time, logo (a file name, or none). The key (`ProjectKey`: lowercase
  letters, digits, dashes, 1 to 40, starting with a letter) is unique and never changes, because
  the command line names projects by key. Where a project's code lives (host, path, repository)
  arrives with the Hosts context.
- **`Application`**: `AddProjectCommand` (answers the new `ProjectId`, refuses a taken key with
  `DuplicateProjectKey`), `ListProjectsQuery`, `FindProjectByKeyQuery` (throws `NotFound`).
- **`Application/Port/CurrentProject`**: the project being looked at. Every page and every other
  context gets the project from here, never from the session. `get()` is the project chosen, or
  null when none is (opening Barney at its root, `clear()`, chooses none) or the chosen one is
  gone; pages that need one go to the dashboard, where one is chosen. `current_project()` gives
  it to templates (`Presentation/Twig/CurrentProjectExtension`).
- **`Infrastructure/Session/SessionCurrentProject`**: keeps the choice in the session (key
  `projects.current`). Moves to the account once Access exists.
- **`Presentation`**: `barney:projects:add <key> <name>`; `POST /projects/choose` (CSRF id
  `projects.choose`, on to a new job afterwards, or back to the dashboard when `then` is
  `dashboard`); the `Projects:Choose` component (every project, in the left column while none is
  chosen, a row each; choosing posts to `projects_choose`, back to the dashboard when chosen there);
  the `Projects:Header` component (the project at
  the top of the left column: its logo, a menu listing every project, each row opening it, and
  "Add a project"; its own settings behind "..."); the project's logo (`POST
  /settings/projects/{key}/logo`, CSRF id `projects.logo`, `Projects:LogoField`).
- **The logo** (`SetProjectLogoCommand`, `RemoveProjectLogoCommand`): drawn again as a 512-pixel
  WebP square, stored through the Storage context in `project-logos/`; the project keeps only the
  file name. Refused without a bucket (`StorageNotConnected`).
- **Renaming** (`RenameProjectCommand`, the pencil beside the project's title in Settings,
  Projects): a name of 1 to 200 characters; the key stays. A new project is called after its
  repository (`docs/decisions/2026-12-01-repository-hostings.md`).
- **Removing** (`RemoveProjectCommand`, sent from the project's page in Settings, Projects, once
  the person has confirmed in its dialog; no code asked, owner 2026-12-01): in one transaction, `ProjectRemoving` (any context
  refuses before anything changes: Runs while a turn is open, Environments while a step runs),
  then `ProjectRemoved` (each context deletes what it holds: Jobs, Conversations, Runs,
  Instructions, Environments, which also queues its container's removal from the host), then the
  project. The logo stays in the bucket for the backups
  (`docs/decisions/2026-11-30-removing-and-credentials.md`).
- Table `projects_project`.
- Pinned by `tests/Projects/Application/ProjectKeysAreUniqueTest` and, for removing,
  `tests/Settings/RemovingTest` (mutation-checked).
