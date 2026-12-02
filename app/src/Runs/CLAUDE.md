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

1. Conversations queues it (`StartTurnCommand`): the job's last finished session made by the same
   provider is resumed, so the agent remembers the conversation (after a switch of provider it
   starts a new one); the turn records its effort (the one chosen in the box,
   which must be one of the provider's levels, `InvalidArgumentException` otherwise, or the
   recommended one; `TurnPreparation::effort`) and its model (the one chosen in the box, which must
   be one of the provider's models, `InvalidArgumentException` otherwise, or null for the
   program's default; `TurnPreparation::model`); `RunTurnWork` goes to the worker. The box's model
   switch is `Runs:Model` (`ModelChoiceQuery`), left of the effort switch `Runs:Effort`.
2. `TurnPreparation` gathers what every turn needs: where the project runs (Environments'
   `EnvironmentTargetQuery`), what Barney gives it (Instructions: a briefing on the job, then the
   guidance, as one file `instructions.md`; the skills as `skills/<name>/SKILL.md`), and the
   command, the program's own files and the credential, with read-only tools (Providers'
   `PrepareTurnQuery`, `ToolAccess::ReadOnly` until building lands). The program's files never
   replace Barney's.
3. Every turn (an answer, a job's naming) is followed a step at a time by
   `TurnStepper`: each work message (`RunTurnWork`, `NameJobWork`) takes one
   step and queues itself again after the step's delay (`TurnStep`), so no worker waits on a turn
   and a worker that stops loses nothing. A queued turn starts once its environment is free (a
   step under way: it waits, an hour at most), still runs its provider (else it fails) and holds
   that provider's program: on an image out of date (`EnvironmentTarget::$imageOutdated`) the turn
   asks for the rebuild itself and waits for it; a rebuild that failed fails the turn with the
   rebuild's own reason. A change of services waiting for a rebuild does not stop a turn. A running turn is read every second from its cursor (1 MB a read
   at most; whole lines only), its action lines saved (Providers' `DescribeProgressQuery`). A read
   that does not reach the container is tried again, five times in a row at most, waiting longer
   each time. When the program has ended, the whole journal is read, the outcome kept
   (`ReadTurnQuery`; with no reason given, the end of its error output), the folder removed, the
   limits and the turn's cost given to its provider (Providers' `ReportLimitsCommand`,
   `RecordSpendingCommand`; a provider gone since is no failure). However a turn ended, and whoever
   ended it, `TurnAnnouncer` tells who waits for it (`TurnEnded` for an answer, `TitleSuggested`
   for a naming) and marks it told (`Turn::announced`); a turn found ended and untold (its worker
   went away in between) is told when its work comes back, and Conversations takes the same turn
   once. A turn past its time (thirty minutes; two for a
   naming, three for a check) or past 64 MB of output is stopped and fails. Whatever goes wrong,
   the turn fails and its program is stopped: it never stays open.
4. `Infrastructure/Docker/DockerTurnRunner`: the turn's folder `/barney/turns/turn-<id>/` is made by
   root; Barney's files there are only readable by the agent; the journal, error output, exit code
   and process group (`pid`) are the agent's to write. The program starts detached (`docker exec
   --detach`) as `agent` in the clone, in a process group of its own (`setsid`), its credential
   passed as one environment variable whose value only the Docker client holds. A read takes the
   exit code before the journal, in one call, so the program's last lines are never missed;
   stopping signals the whole group (procps' `/bin/kill`, as `agent`).
5. **Nothing waits for ever**: `ExpireStaleTurns`, every five minutes on the quick worker
   (`Infrastructure/Schedule/RunsSchedule`, transport `scheduler_runs`), fails a turn still open
   ten minutes past the longest it may run, or queued past the longest it may wait, and tells its
   conversation (the job goes back to the owner). While a turn
   runs, its environment is neither rebuilt nor set up (Environments' `TurnsInProgress`, answered
   by `Infrastructure/Environments/RunsTurnsInProgress`).

**For the dashboard**, `TurnActivityQuery` answers the turns open in every project (with the last
action of each) and the ones that ended since a time, with their tokens; port `TurnActivity`
(`Infrastructure/Persistence/DoctrineTurnActivity`, reads that refresh what is in memory).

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

## A project removed

`Application/Event/ProjectRemovingHandler` refuses the removal while a turn of the project is
queued or running (`TurnsStillOpen`); `ProjectRemovedHandler` then deletes its turns, the ledger
of what they cost with them. A turn that ends refused by its provider reports it in the
provider's words (`ReportCredentialCommand`: the key refused on a 401, another lasting refusal,
any other 4xx but 429, as `rejection`).

## Turns that checked a provider

Until 2026-11-30 a new provider was checked with a turn in a project's environment (purpose
`check`, no job: `Turn::jobId()` is null only for these, `job()` throws for them). Barney now
checks a credential itself (Providers' `CheckCredentialCommand`,
`docs/decisions/2026-11-30-providers-from-the-project.md`); the old check turns stay in the ledger,
which is why `TurnPurpose::Check` is kept. No new ones are made.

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
