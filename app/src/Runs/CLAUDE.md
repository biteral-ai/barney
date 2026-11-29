# Runs

The turns of Barney's agents: one run of the provider's program in a project's environment, for
one job, with a person's message. The ledger of what the agents did and what it cost.

## The model

- **`Domain/Turn/Turn`**: project, job, provider, the message, the session it resumes, its
  status (`TurnStatus`: queued, running, finished, failed; never back), when it was queued,
  started and ended, a line per action the agent took (the last 200), the reply, the session the
  next turn resumes, the tokens per model and their total, why it failed. `cursor` is how much of
  the turn's journal has been read.

## How a turn runs

1. Conversations queues it (`StartTurnCommand`): the job's last finished session is resumed, so
   the agent remembers the conversation; the turn records its effort (the one chosen in the box,
   which must be one of the provider's levels, `InvalidArgumentException` otherwise, or the
   recommended one; `TurnPreparation::effort`); `RunTurnWork` goes to the worker.
2. `TurnPreparation` gathers what every turn needs: where the project runs (Environments'
   `EnvironmentTargetQuery`), what Barney gives it (Instructions: a briefing on the job, then the
   guidance, as one file `instructions.md`; the skills as `skills/<name>/SKILL.md`), and the
   command, the program's own files and the credential, with read-only tools (Providers'
   `PrepareTurnQuery`, `ToolAccess::ReadOnly` until building lands). The program's files never
   replace Barney's.
3. `RunTurnWorkHandler` (work bus) starts it through the `TurnRunner` port and follows it: every
   second it reads the journal from the cursor (whole lines only), turns them into action lines
   (Providers' `DescribeProgressQuery`) and saves at most every two seconds; when the program has
   ended it reads the outcome (`ReadTurnQuery`), keeps tokens and limits, removes the turn's folder
   and publishes `TurnEnded`. A worker that restarts finds the turn running and goes on from the
   cursor. A turn longer than thirty minutes is given up.
4. `Infrastructure/Docker/DockerTurnRunner`: the turn's folder `/barney/turns/turn-<id>/` is made by
   root; Barney's files there are only readable by the agent; the journal, error output and exit
   code are the agent's to write. The program starts detached (`docker exec --detach`) as `agent`
   in the clone, its credential passed as one environment variable whose value only the Docker
   client holds.

`TryTurnHandler` (`barney:runs:try`) takes the same steps for one question outside any job and
waits for the answer.

## Naming a job

A job started by writing is named from its first message by a turn of purpose `title`
(`TurnPurpose`; every other turn is an `answer`). `NameJobCommand` records it and queues
`NameJobWork`, a `QuickWork` done by the second worker (`worker-quick`, transport `quick`), so it
runs beside the first answer instead of after it. `NameJobWorkHandler` prepares it with
`TurnPreparation::prepareLight`: the program's lightest model (`AgentProgram::lightModel`, `haiku`
for Claude Code), no tools, no instructions, no session, and for Claude Code a one-line system
prompt in place of its own (measured: about 2,900 tokens instead of about 8,900). It waits two
minutes at most, keeps the tokens (the job's cost lists it as "Naming the job") and publishes
`TitleSuggested`, with no title when it failed. A title turn never counts as the job's open turn
(`JobTurnsView::open`), and its session is never resumed. `ForgetJobTurnsCommand` deletes a job's
turns when the job is deleted.

## Checking a provider

The provider wizard's last step (`Presentation/Http/ProviderSetupController`, Settings, Providers,
`/settings/providers/<key>/setup`) switches the projects ticked to the new provider (Environments'
`SwitchProviderCommand`, a rebuild each) and checks it: `CheckProviderCommand` records a turn of
purpose `check` (no job: `Turn::jobId()` is null only for these; `job()` throws for them) and
queues `CheckProviderWork` on the work worker. `CheckProviderWorkHandler` comes back every ten
seconds (the work queue's delay), an hour at most, while the environment is still rebuilding, so
the check never runs on the old container; a rebuild that failed fails it with the rebuild's
failure. Then it runs the provider's own model once, with no tools and no instructions
(`TurnPreparation::prepareCheck`), on `CheckProviderHandler::QUESTION`, three minutes at most;
its tokens are in the ledger like any turn's. `ProviderCheckQuery` answers the provider's last
check. The page follows the rebuilds and the check until they end; a refused credential can be
replaced there and checked again.

## Verified on sarge, 2026-11-27

Two real conversations on a job of Barney's own project, through the web: the agent searched
the clone (its actions showing live), answered in 7 to 17 seconds, the second turn resumed the
first one's session, and each answer shows its tokens.

Earlier, with the first try:

A real turn in Barney's own environment with a `claude setup-token` token: it followed a guide
and a skill written in Barney and read the repository's README, in 7 seconds; it reported its
tokens per model and the weekly limit; it left no turn files behind and the token is in no file
in the container. The session's own files stay in the agent's home volume, so a later turn can
resume it.

## Tests

`tests/Runs/Application/TryingATurnTest` (instructions arrive as files, the turn only reads, the
credential is never in the command, the limits are kept), `CheckingAProviderTest` (a check waits
for the rebuild), `tests/Settings/ProviderWizardTest` (the wizard end to end), and the
conversation tests in `tests/Conversations`.
