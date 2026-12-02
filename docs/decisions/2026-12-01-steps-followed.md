# An environment's steps are followed as turns are

2026-12-01. From the review of that day (bugs B1, B2, B5, B9, B10, B11 and the leftover command
checked on sarge).

## What was wrong

A build, a clone or a setup was "busy" for as long as it had printed something in the last fifteen
minutes, counted from when it was asked for. One worker does every project's steps one after the
other, each up to an hour. So a step waiting behind a long one, or a setup silent for fifteen
minutes, looked idle: it could be started twice, a turn started under a rebuild, the project
removed. A worker restarted mid-step recorded nothing, and the queue ran the step again by itself
65 minutes later. A command cut at its time limit went on running in the container. A failure was
recorded only when none was stored, and a success of start or stop never cleared it.

## What was decided

- **A step is asked for, then taken.** `Environment::begin()` marks it under an id of its own
  (`activityId`, `activityAskedAt`); the worker that takes it stamps `activityStartedAt`
  (`take()`). Asked for and not taken, it waits for a worker and never expires. Only what carries
  the id reports on the step or ends it (`heard`, `alive`, `finish`).
- **The worker says it is alive on a timer, not on output** (`FollowedStep::goesOn()`, about once
  a second through `WorkHosts::docker()`'s `$goesOn`), saved every two seconds.
- **A sweep ends what its worker left** (`ExpireStaleSteps`, every minute on
  `scheduler_environments`): a taken step whose worker has been silent for
  `Environment::STALE_SECONDS` is ended as failed, and what it left running in the container is
  ended by the quick worker (`EndLeftoverWork`).
- **A message given twice never runs a step twice.** `StepRunner::run()` does nothing for an id
  that is no longer the environment's step, and ends as failed a step that was taken before.
- **One place records how a step went**: `StepRunner`. The steps (`EnvironmentSteps`) only throw.
  A failure is kept with its step (`lastFailureStep`) and its causes
  (`2026-12-01-saying-why.md`); a step that goes well clears the failure of a step no further
  along than itself (`Step::rank()`), so a fetch that works does not hide a setup that failed.
- **A step can be stopped** (`StopEnvironmentStepCommand`, "Stop" on the project's page): one
  still waiting is cancelled at once; a running one is marked (`stopAsked`), which its worker
  reads from the table every two seconds, then ends on the host.
- **What a step runs in the container is a process group Barney can end**
  (`DockerProjectContainers::inGroup()`: `setsid --wait`, the group's number in
  `/tmp/barney-step.pid`): at the time limit, on a stop, and by the sweep. Checked on sarge: exit
  codes pass through, a time limit and a stop leave nothing running.
- **A time limit answers a result** (`DockerResult::$timedOut`), never Symfony's exception with
  the whole command line in it; a followed command keeps only the end of what it printed in the
  worker's memory (`DockerResult::FOLLOWED_BYTES`).
- **The console does a step through the same runner** (`StepRunner::now()`), outside the command
  bus: the three synchronous commands (create, clone, run) are gone, with their transaction held
  open across a build and their failure rolled back.
- **One class asks for a step** (`StepStarter`), where six handlers each did it their own way.

## A turn's end always reaches its conversation

`TurnAnnouncer` tells whoever waits for a turn how it ended, whoever ended it (the work that
followed it, the sweep of stale turns, a failure of Barney's own); the turn is marked told
(`announcedAt`) once its event went out, and a turn found ended and untold is told when its work
comes back. The conversation takes the same turn once (`MessageRepository::hasOfTurn`).

## Also

- A turn on an image out of date (`imageOutdated`: another provider, its program updated while a
  turn ran) asks for the rebuild itself and waits; a rebuild that failed fails the turn with the
  rebuild's reason. A change of services waiting for a rebuild no longer stops turns.
- Whether a container runs is read from the sampler's figures, never from the host in a page's
  request; unknown is shown as nothing, no longer as "does not exist".
- A container's removal that fails queues itself again, later each time, five times.
- The SSH client's shared connection lives in each container's own `/tmp`: Barney's services
  share the folder of keys, and one restarting no longer cuts the others' commands.

Pinned by `EnvironmentTest`, `CreatingAnEnvironmentTest`, `RemovingAContainerTest`,
`ExpiringStaleTurnsTest` and `TurnsAndRebuildsTest`.
