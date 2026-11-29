# Environments

Each project's environment: one container on a work host, with the project's clone and its own
Docker running the project's dev services, unprivileged under Sysbox. Design and the tests behind
it: `docs/decisions/2026-11-27-building-on-project-containers.md`,
`docs/decisions/2026-11-27-project-containers.md`.

## The model

- **`Domain/Environment/Environment`**, one per project: host, repository (`Repository`, a GitHub
  SSH address), extra Debian packages, limits (`name=soft:hard`), the project's setup and start
  commands, the deploy key, the last failure, and the `Stage`: configured, created (container up,
  deploy key made), cloned, ready (setup succeeded). Stages are reached in order; changing host,
  packages or limits goes back to configured (the container must be recreated), another
  repository back to created (a new clone). Another AI provider (`useProvider`,
  `SwitchProviderCommand`) keeps the stage reached and marks the container to rebuild
  (`rebuildNeeded`): the clone, its setup and the inner Docker are on volumes the new container
  keeps. A rebuild (the create step) clears the mark and never takes the stage back.
- **Names on the host** come from the project's key: container `barney-<key>`, image
  `barney-project-<key>`, volumes `barney-<key>-docker` (the inner Docker, `/var/lib/docker`),
  `barney-<key>-work` (`/work`, the clone is `/work/<key>`) and `barney-<key>-home` (the agent's
  home: the deploy key, later the provider's session files). The volumes outlive the container.

## Steps and the worker

- **`Application/Command/EnvironmentSteps`** holds every step (create, clone, setup, start); the
  console's commands and the worker both call it. Clone also fills the setup and start commands
  the owner has not given, from the repository (`ProjectCommands`: a Makefile's `init`/`setup`/
  `install`/`bootstrap` and `start`/`up`/`run`/`dev`, else its Compose file), never replacing the
  owner's.
- **In the background**: `StartEnvironmentStepCommand` marks the environment busy (`Environment::
  begin`, refused while another step runs, unless that one has printed nothing for fifteen
  minutes) and queues `EnvironmentStepWork`; `EnvironmentStepWorkHandler` (work bus) runs it in
  the worker, saving the output on the environment at most every two seconds, and always frees it.
- **Settings, Projects** (`Presentation/Http/ProjectsController`, `templates/settings/projects.html.twig`):
  opens on its empty state; + (`/settings/new/projects`) adds a project (project and environment
  described together, the build starts at once), then a
  page that shows whichever step it reached: building, the deploy key with the link to add it,
  the guessed commands to confirm, ready (start, fetch, setup again, rebuild). While a step runs,
  its part of the page refreshes itself.

## Where things are

- **`Application`**: `ConfigureEnvironmentCommand`, `CreateEnvironmentCommand` (answers the
  deploy key), `CloneRepositoryCommand`, `RunProjectCommandCommand` (setup or start; carries an
  optional closure for live output, used by the console), `ShowEnvironmentQuery`. Port
  `ProjectContainers`; every step is safe to repeat, and a failure is kept on the environment.
- **`Infrastructure/Docker`**: `DockerProjectContainers` (through Hosts' `WorkHosts`): builds the
  image from `ProjectImage`'s recipe sent as text (no files), makes the volumes and the
  `barney-projects` network, recreates the container (`sysbox-runc`, restart unless stopped, the
  limits), waits for its Docker, makes the deploy key as `agent` and trusts GitHub's SSH key only
  when its fingerprint is the one GitHub publishes, clones or fetches as `agent` (a fetch first points
  the clone's `origin` at the project's repository, which may have moved since), runs commands as
  `agent` in the clone.
- **`ProjectImage`**: Debian trixie, Docker with Compose (also as `docker-compose`), git, make,
  SSH client, user `agent` in the `docker` group; the first process is the inner `dockerd`.
- **`Presentation/Console`**: `barney:environments:configure <project> <host> <repository>
  [--package=]... [--limit=]... [--setup=] [--start=]`, `barney:environments:create <project>`,
  `barney:environments:clone <project>`, `barney:environments:run <project> setup|start`,
  `barney:environments:show <project>`.
- Table `environments_environment`.

## Not here yet

Secret files (a project's untracked `.env`), previews, removing an environment.

## Tests

`tests/Environments/Domain/EnvironmentTest` (nothing but names and limits reach the image and the
container; stage order), `tests/Environments/Application/CreatingAnEnvironmentTest` (the path with
a stand-in host: separate containers and volumes per project, failures kept, setup makes it
ready), `tests/Environments/Infrastructure/ProjectImageTest`.
