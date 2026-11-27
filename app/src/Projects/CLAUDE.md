# Projects

The projects Lenny works on, and which one the person is looking at. Everything else in Lenny
belongs to one project (`docs/decisions/2026-11-27-one-project-at-a-time.md`).

- **`Domain/Project/Project`**: id, key, name, creation time. The key (`ProjectKey`: lowercase
  letters, digits, dashes, 1 to 40, starting with a letter) is unique and never changes, because
  the command line names projects by key. Where a project's code lives (host, path, repository)
  arrives with the Hosts context.
- **`Application`**: `AddProjectCommand` (answers the new `ProjectId`, refuses a taken key with
  `DuplicateProjectKey`), `ListProjectsQuery`, `FindProjectByKeyQuery` (throws `NotFound`).
- **`Application/Port/CurrentProject`**: the project being looked at. Every page and every other
  context gets the project from here, never from the session. `get()` falls back to the first
  project when none was chosen or the chosen one is gone; null only when there are no projects.
- **`Infrastructure/Session/SessionCurrentProject`**: keeps the choice in the session (key
  `projects.current`). Moves to the account once Access exists.
- **`Presentation`**: `lenny:projects:add <key> <name>`; `POST /projects/choose` (CSRF id
  `projects.choose`, back to the Inbox afterwards); the `Projects:ProjectSwitcher` component.
- Table `projects_project`.
- Pinned by `tests/Projects/Application/ProjectKeysAreUniqueTest`.
