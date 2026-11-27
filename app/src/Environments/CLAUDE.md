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
  repository back to created (a new clone).
- **Names on the host** come from the project's key: container `lenny-<key>`, image
  `lenny-project-<key>`, volumes `lenny-<key>-docker` (the inner Docker, `/var/lib/docker`),
  `lenny-<key>-work` (`/work`, the clone is `/work/<key>`) and `lenny-<key>-home` (the agent's
  home: the deploy key, later the provider's session files). The volumes outlive the container.

## Where things are

- **`Application`**: `ConfigureEnvironmentCommand`, `CreateEnvironmentCommand` (answers the
  deploy key), `CloneRepositoryCommand`, `RunProjectCommandCommand` (setup or start; carries an
  optional closure for live output, used by the console), `ShowEnvironmentQuery`. Port
  `ProjectContainers`; every step is safe to repeat, and a failure is kept on the environment.
- **`Infrastructure/Docker`**: `DockerProjectContainers` (through Hosts' `WorkHosts`): builds the
  image from `ProjectImage`'s recipe sent as text (no files), makes the volumes and the
  `lenny-projects` network, recreates the container (`sysbox-runc`, restart unless stopped, the
  limits), waits for its Docker, makes the deploy key as `agent` and trusts GitHub's SSH key only
  when its fingerprint is the one GitHub publishes, clones or fetches as `agent`, runs commands as
  `agent` in the clone.
- **`ProjectImage`**: Debian trixie, Docker with Compose (also as `docker-compose`), git, make,
  SSH client, user `agent` in the `docker` group; the first process is the inner `dockerd`.
- **`Presentation/Console`**: `lenny:environments:configure <project> <host> <repository>
  [--package=]... [--limit=]... [--setup=] [--start=]`, `lenny:environments:create <project>`,
  `lenny:environments:clone <project>`, `lenny:environments:run <project> setup|start`,
  `lenny:environments:show <project>`.
- Table `environments_environment`.

## Not here yet

Secret files (a project's untracked `.env`), the provider's CLI in the image, previews, and the
Settings screens. Long steps run in the console's own process; the worker comes with Runs.

## Tests

`tests/Environments/Domain/EnvironmentTest` (nothing but names and limits reach the image and the
container; stage order), `tests/Environments/Application/CreatingAnEnvironmentTest` (the path with
a stand-in host: separate containers and volumes per project, failures kept, setup makes it
ready), `tests/Environments/Infrastructure/ProjectImageTest`.
