# Saying why a step stopped

2026-12-01. Owner: "if a setup fails, we should detect what is failing and instruct the user
accordingly to fix it or provide the data necessary to set up the project successfully".

## Decided

- **A failure has causes.** A step that stops is read by every `Symptom`
  (`Environments/Application/Diagnosis`), each knowing one cause in what the real tool prints: a
  file the project needs, a program the image lacks, a command that wants to be root, the
  repository's server refusing the key, a private image, a package registry, a variable without a
  value, a kernel setting of the host, memory, disk, Docker Hub's limit, the project's own Docker
  down, the time limit. What they find is kept on the environment as `Problem`s (`ProblemKind`,
  what it is about, the lines that show it). None found: the cause is `unknown`, with the end of
  the output as evidence. A new cause is a class, a case of `ProblemKind` and its text.
- **Every cause has its remedy on the page** (`Environments:Problems`): a missing file is added
  in its row; packages go in the image with a rebuild (`ProgramPackages` says which bring a
  program; what a command tried to install as root is read from the command); a host setting is
  given as the line to run there; an unknown cause offers to ask the project's agent.
- **What can be foreseen is told before the setup runs.** After each clone or fetch, and before
  each setup, the look at the clone also asks which programs the chosen commands call
  (`CommandPrograms`) that the image lacks, and whether they ask to be root; with the files the
  Compose file reads, they are the setup's needs. A Compose file that cannot be read is said,
  with Compose's own words, and leaves what was known about services and files as it was.
- **Asking the agent is the person's choice** (`AskAboutStepController`, in Conversations): a job
  is opened in the project with the step, its failure and the end of what it printed. It spends
  the provider's tokens, so Barney never does it by itself.
- **The host's installation script raises what projects' services need of the kernel**
  (`vm.max_map_count`, the inotify limits), so the two most common host causes do not happen.

The old way a missing program was told (a package list on each way the clone offers, for npm and
corepack only) is gone: the look at the chosen commands covers every program.

Pinned by `DiagnosisTest` (each cause against the real tool's output, Litmind's own failure among
them), `CommandProgramsTest`, `CreatingAnEnvironmentTest`, `DevEnvironmentTest` and
`AskingAboutAStepTest`. Checked on sarge: Litmind's setup, run without its `app/.env`, is recorded
as `missing-file app/.env` with the line that says so.
