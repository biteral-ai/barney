# Environments

Each project's environment: one container on a work host, with the project's clone and its own
Docker running the project's dev services, unprivileged under Sysbox. Design and the tests behind
it: `docs/decisions/2026-11-27-building-on-project-containers.md`,
`docs/decisions/2026-11-27-project-containers.md`.

## The model

- **`Domain/Environment/Environment`**, one per project: host, repository (`Repository`: its
  `RepositoryHosting` and the `SshAddress` it is cloned with; for a server of the owner's own, the
  server's `HostKey` read and confirmed, for that server only;
  `docs/decisions/2026-12-01-repository-hostings.md`), extra Debian packages, limits (`name=soft:hard`), the project's setup, start and
  stop commands with where they come from (`commandsFrom`: one of its `setups`, the ways the
  clone offers as `ProjectSetup`s, or `custom`), the deploy key, the last failure, and the `Stage`: configured, created (container up,
  deploy key made), cloned, ready (setup succeeded). Stages are reached in order; changing host,
  packages or limits goes back to configured (the container must be recreated), another
  repository back to created (a new clone). Another AI provider (`useProvider`,
  `SwitchProviderCommand`) keeps the stage reached and marks the container to rebuild
  (`rebuildNeeded`): the clone, its setup and the inner Docker are on volumes the new container
  keeps. A rebuild (the create step) clears the mark and never takes the stage back. So does
  adding packages to the image (`addPackages`, `AddPackagesCommand`: what a command lacked, or
  wanted to install as root). The last failure is kept with its step and its causes until a step
  at least as far along goes well. No environment is made for a project whose key is one of
  `RESERVED_KEYS` (the names of Barney's own containers on a work host). Limits are ulimits
  (`name=soft:hard`) or what the whole container may use (`memory=8g`, `cpus=4`).
- **Names on the host** come from the project's key: container `barney-<key>`, image
  `barney-project-<key>`, volumes `barney-<key>-docker` (the inner Docker, `/var/lib/docker`),
  `barney-<key>-work` (`/work`, the clone is `/work/<key>`) and `barney-<key>-home` (the agent's
  home: the deploy key, later the provider's session files). The volumes outlive the container.

## Steps and the worker

`docs/decisions/2026-12-01-steps-followed.md`.

- **`Domain/Environment/Step`**: create, clone, setup, start, stop, in the order they come
  (`rank()`). **`Application/Command/EnvironmentSteps`** holds what each does and only throws;
  it never records an outcome. Clone and setup also look at the clone (`look()`:
  `ProjectContainers::detect`, `Infrastructure/Docker/RepositoryProbe`: a Makefile of any name
  make reads, a Taskfile and a justfile through `task` and `just` themselves, each with its
  `init`/`setup`/`install`/`bootstrap`, `start`/`up`/`run`/`dev` and `stop`/`down`; the usual
  scripts; a dev container's description; a Compose file; each language's manifest with its own
  tool's install: `docs/decisions/2026-12-01-more-kinds.md`) and keep every way found;
  the first with something to run fills the commands when none was given, never replacing the
  owner's. What could not be read (a Compose file Compose refuses) is said and leaves what was
  known as it was. The project image holds make, just and a pinned Task
  (`ProjectImage::TASK_VERSION`, checked by its SHA-256).
- **Asking for a step**: `StepStarter` is the one way (`StartEnvironmentStepCommand`,
  `SwitchProviderCommand`, `AddPackagesCommand`, `TrustHostKeyCommand`, `ChooseServicesCommand`,
  `ProgramUpdatedHandler` all go through it). It refuses a rebuild or a setup while an agent's
  turn runs there (`TurnsInProgress`, `TurnRunning`), marks the step asked for under an id
  (`Environment::begin`, refused while another is asked for or runs: `EnvironmentBusy`; the
  description cannot change meanwhile either) and queues `EnvironmentStepWork` with that id.
- **Doing it**: `StepRunner` (the worker's `EnvironmentStepWorkHandler`, and the console through
  `StepRunner::now()`). It takes the step (`take`), follows it (`FollowedStep`: the output saved at
  most every two seconds, the worker marked alive about once a second, a stop looked for every two
  seconds), and is the one place that records how it went: `Environment::finish` with the failure
  and its causes, or none. A message whose id is not the environment's step does nothing; one
  given a second time by the queue ends the step as failed and never runs it again.
- **The start command may keep running** (`ProjectContainers::start`): started detached in a
  group of its own (`/tmp/barney-start/pid`), watched for `EnvironmentSteps::START_WATCH_SECONDS`;
  one that ends brought the services up, one that goes on is a server in the foreground, left
  running, its output in `ProjectContainers::START_LOG`. The stop step runs the stop command, if
  any, and ends what the start left (`endStarted`).
- **Stopping a step**: `StopEnvironmentStepCommand` cancels a step still waiting, marks a running one;
  its worker ends it on the host. What a step runs in the container is a process group
  (`DockerProjectContainers::inGroup`, `/tmp/barney-step.pid`), ended at the time limit, on a
  stop, and by `EndLeftoverWork` after the sweep.
- **The sweep**: `ExpireStaleSteps`, every minute (`Infrastructure/Schedule/EnvironmentsSchedule`,
  transport `scheduler_environments`, the quick worker): a taken step whose worker has been silent
  for `Environment::STALE_SECONDS` ends as failed. A step only asked for never expires.
- **Why a step stopped** (`Application/Diagnosis`, `docs/decisions/2026-12-01-saying-why.md`):
  `Diagnosis` asks every `Symptom` (tagged in `config/services.yaml`); what they find is kept as
  `Problem`s with the failure. `CommandPrograms` reads the programs the chosen commands call,
  `ProjectContainers::lacking` says which the image lacks, `ProgramPackages` which Debian packages
  bring them: the look keeps what it foresees (`Environment::foresee`).
- **Settings, Projects** (`Presentation/Http`: `ProjectsController` the list, adding, the page,
  the name, the removal; `ProjectStepsController` what runs on the host; `ProjectSettingsController`
  the commands, private files, services and provider; `ProjectPage` what they share;
  `templates/settings/projects.html.twig` and `templates/components/Environments/`;
  `docs/decisions/2026-12-01-guided-setup.md`): opens on its empty state; + adds a project
  (project and environment described together, with one of the AI providers configured; the build
  starts at once; its key made from its repository's name, never one of
  `Environment::RESERVED_KEYS`). Until the project is ready its page is a wizard: the steps, what
  the current one needs as a list of `Need`s (the setup command with its choice in place, the
  programs, each needed file with its editor, started from the repository's template), a step
  that stopped as `Problem`s with their remedies, and the step's action in the pane's foot ("Run
  the setup", what stops it beside it, "Run it anyway"; "Stop" while one runs). Once ready: Start,
  Stop and a menu, and tabs (links: `?tab=`): Dev environment (`ChooseCommandsCommand`), Private
  files, Services exposed (`Domain/Environment/Service`, found in the Compose file at each clone
  or added; `ChooseServicesCommand`: on a port of the work host from
  `Service::FIRST_PORT`..`LAST_PORT`, unique per host and published by the container, or by name
  through the host's proxy, `Application/Command/HostRoutes` and
  `Infrastructure/Docker/DockerHostProxy`, on `HostProxy::HTTPS_PORT` 8443 and `HTTP_PORT` 8080;
  the proxy is rewritten after each build and before a container is removed) and AI provider
  (`SwitchProviderCommand`; `docs/decisions/2026-11-30-providers-from-the-project.md`), each
  form's button in the foot. While a step runs, its part of the page and the foot refresh
  themselves, never a form; when `EnvironmentView::$stamp` changes, the whole page loads again.
  Removing the project is the quiet button at the foot of the details column. Pinned by
  `tests/Settings/ProjectProviderTest`, `DevEnvironmentTest`, `ServicesExposedTest` (the proxy is
  a stand-in in tests, `tests/Support/StandInProxy`) and `PrivateFilesTest`.

## Where things are

- **`Application`**: `ConfigureEnvironmentCommand`, the commands above, `ShowEnvironmentQuery`
  (whether the container runs comes from the sampler's figures, never from the host),
  `ListEnvironmentOutputsQuery` (each environment's last step and its output, for the terminal
  logs panel: `app/src/Terminals/CLAUDE.md`). Port `ProjectContainers`; every step is safe to
  repeat. A provider's program updated (Providers' `ProgramUpdated`,
  `Application/Event/ProgramUpdatedHandler`) marks every built environment using it out of date
  (`imageOutdated`: no turn runs on it until rebuilt) and rebuilds the idle ones at once; the next
  turn asked of a busy one starts the rebuild itself. A project removed: `ProjectRemovingHandler`
  refuses while a step runs, `ProjectRemovedHandler` deletes the environment and queues
  `RemoveContainerWork` (steps worker: `ProjectContainers::remove()`, the container, network,
  image and volumes, passing over what is gone; a failure queues it again, later each time,
  `RemoveContainerWorkHandler::ATTEMPTS` times, then it is kept in `failed`).
- **`Infrastructure/Git`**: the hostings behind the `GitHostings` port (`KnownGitHostings`):
  `GitHubHosting`, `GitLabHosting`, `BitbucketHosting` (sharing `ForgeHosting`: their servers, the
  shape of a path, the web addresses that name a repository, the published key, the deploy key
  page) and `OwnServerHosting` (any other SSH address; no published key). A new forge is a case of
  `RepositoryHosting`, a class and a line in `KnownGitHostings`. Pinned by
  `tests/Environments/Infrastructure/GitHostingsTest` and `tests/Settings/RepositoryHostingsTest`
  (mutation-checked on the fingerprint, the server the key is for, the published keys and nothing
  cloned before the owner confirms).
- **`Infrastructure/Usage`**: the answers to Providers' `ProviderUsers` and Hosts' `HostUsers`
  (which projects use a provider, which have their environment on a host), so neither is removed
  from under a project.
- **`Infrastructure/Docker`**: `DockerProjectContainers` (through Hosts' `WorkHosts`): builds the
  image from `ProjectImage`'s recipe sent as text (no files), makes the volumes and the
  project's own network (`barney-<key>-net`: no project reaches another's services), recreates the
  container (`sysbox-runc`, restart unless stopped, at most `PROCESSES` processes, the
  limits), waits for its Docker, makes the deploy key as `agent`, reads a server's key
  (`readHostKey`: ED25519, else ECDSA, else RSA), clones or fetches as `agent` with that one
  server's key in `known_hosts`, written before each (the address after `--`) (a fetch first points
  the clone's `origin` at the project's repository, which may have moved since), runs commands as
  `agent` in the clone.
- **`ProjectImage`**: Debian trixie, Docker with Compose (also as `docker-compose`), git, make,
  SSH client, user `agent` in the `docker` group; the first process is the inner `dockerd`.
- **`Presentation/Console`**: `barney:environments:configure <project> <host> <repository>
  [--package=]... [--limit=]... [--setup=] [--start=] [--provider=]`, `barney:environments:create
  <project>`, `barney:environments:clone <project>`, `barney:environments:run <project>
  setup|start|stop [--background]`, `barney:environments:show <project>`. The three that do a step
  do it through `StepRunner::now()`, as the worker would.
- Table `environments_environment`.

## Figures: what the containers use

For the dashboard (`docs/decisions/2026-11-29-dashboard.md`). Read all the time, never on a page's
request: one `docker stats` sample takes about two seconds, a stream sends one a second.

- **`Application/Figures/FiguresSampler`**, run by `barney:environments:sample` (the `sampler`
  Compose service, restarted every hour like the workers): two feeds per project container, kept
  open (`FeedSlot`): the container as its host sees it (`docker stats barney-<key>`: everything
  inside it, the agent's turns included) and the containers inside it (`docker exec barney-<key>
  docker stats`: its dev services). It reads which containers exist every 30 seconds
  (`WatchedContainers`, every environment past `configured`, read afresh from the database), asks
  each host its memory and processors once, saves every 2 seconds, keeps each container's last
  10 readings of CPU and memory (of its own limit, or of 1 GiB without one: Docker reports the
  host's whole memory then), one per save (`recent`, for the dashboard's meters), and each project's total
  over the last hour, a point every 10 seconds.
- **A feed that ends** (a stopped container, a host that does not answer) is forgotten at once
  and opened again after 5 seconds, doubling to a minute at most; one silent for 30 seconds is
  closed and opened again. Its reason is the project's `failure` until it gives figures again.
- **Ports**: `ContainerFeeds` (`Infrastructure/Docker/DockerContainerFeeds`, through Hosts'
  `WorkHostStreams`; `DockerStatsFrames` reads Docker's redrawn screen), `WatchedContainers`
  (`DoctrineWatchedContainers`), `FiguresStore` (`Infrastructure/Figures/FileFiguresStore`:
  `var/state/figures.json`, replaced whole by a rename; not in the database, which it would keep
  busy, nor in backups, since it describes the moment).
- **`ContainerFiguresQuery`** answers the latest figures and whether they are current (saved in
  the last 15 seconds: older means the sampler is not running). `barney:environments:figures`
  prints them. CPU is a percentage of one processor.

## Private files

Files a project needs that its repository does not hold, an `.env` of secrets above all
(`docs/decisions/2026-12-01-private-files.md`).

- **Found at each clone or fetch** (`RepositoryProbe::candidates`, then `CHECK` with their paths as
  arguments): those the Compose file reads (`env_file`, unless `required: false`, inside the
  clone) and those a tracked template stands for (`X.example`, `X.sample` for `X`). One the
  repository tracks is not needed; one the clone holds that Barney does not keep is the project's
  own making, not needed either (`Environment::filesNeeded`). Those read by Compose are required:
  missing, they put a warning by the step (`missingFiles`).
- **Kept sealed** (`Domain/Environment/PrivateFile`, path a `ClonePath`: inside the clone, not in
  `.git`; at most `Environment::MAX_PRIVATE_FILES`, `PrivateFile::MAX_BYTES` each, measured before
  sealing): `KeepPrivateFileCommand` seals with Shared's `Secrets`, `ForgetPrivateFileCommand`.
  Never shown again. What can show or replace one asks who the person is (`Access:Confirm`,
  `ConfirmIdentityCommand` first, in `ProjectSettingsController`): replacing one (only from its
  own row: the form that adds a file never replaces), removing one, and changing the commands of
  a project that keeps some, since a command can print them. The form field is `privateFile`,
  redacted from the logs (`RedactSecretsProcessor`). A needed file's editor starts from what the
  repository's own template holds (`NeededFile::$templateText`, read at each look, at most
  `NeededFile::MAX_TEMPLATE_BYTES`).
- **Put in the clone** by `EnvironmentSteps` after each clone or fetch (before the look, so a file
  Barney keeps still counts as needed) and before each setup, start and stop:
  `ProjectContainers::writePrivateFiles`. `DockerProjectContainers` lists them first in a block of
  its own in the clone's `.git/info/exclude` (git never sees them) and deletes those it listed
  before that are no longer kept, then writes each with its contents on the standard input only;
  a path that would land outside the clone or in `.git` (through a link), or on a file the
  repository tracks, is refused. Written as any file of the clone (the agent's, `644`), so the
  project's own services can read it; the agents working in the clone can read it too.

## Tests

`tests/Environments/Figures` (Docker's frames read in pieces; a feed that ends forgotten at once
and opened again less and less often; a silent one opened again; a project gone, its feeds closed;
an hour of history at most; each container's last ten CPU and memory readings, a container gone
forgotten; old figures say so; mutation-checked),
`tests/Environments/Domain/EnvironmentTest` (nothing but names and limits reach the image and the
container; stage order; a step asked for, taken once, reported on by its own id only, stopped,
expired; a failure kept until a step as far along goes well; reserved keys; a private file's path
stays in the clone and out of `.git`, the files needed, at most twenty),
`tests/Environments/Application/CreatingAnEnvironmentTest` (the path with a stand-in host:
separate containers and volumes per project, failures kept with their step, a step given twice
not run twice, a cancelled and a stopped one, a Compose file that cannot be read, a program the
image lacks told before the setup), `DiagnosisTest` (each cause against the real tool's output),
`CommandProgramsTest`, `RemovingAContainerTest`, `tests/Settings/PrivateFilesTest` (needed files
told; kept sealed, never shown, put in the clone as typed; replacing, removing and changing the
commands ask who the person is; the cap and the path; mutation-checked), `DevEnvironmentTest`
(the wizard: commands, a step that stopped with its cause and remedy, stopping a step),
`RepositoryProbeTest`, `tests/Environments/Infrastructure/ProjectContainerIsolationTest`,
`HostProxyTouchesOnlyItsOwnContainerTest` (mutation-checked), `ProjectImageTest`.
