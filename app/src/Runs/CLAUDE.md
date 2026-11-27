# Runs

The turns of Lenny's agents: one run of the provider's program in a project's environment, for
one item, with a person's message. The ledger of what the agents did and what it cost.

## The model

- **`Domain/Turn/Turn`**: project, item, provider, the message, the session it resumes, its
  status (`TurnStatus`: queued, running, finished, failed; never back), when it was queued,
  started and ended, a line per action the agent took (the last 200), the reply, the session the
  next turn resumes, the tokens per model and their total, why it failed. `cursor` is how much of
  the turn's journal has been read.

## How a turn runs

1. Conversations queues it (`StartTurnCommand`): the item's last finished session is resumed, so
   the agent remembers the conversation; `RunTurnWork` goes to the worker.
2. `TurnPreparation` gathers what every turn needs: where the project runs (Environments'
   `EnvironmentTargetQuery`), what Lenny gives it (Instructions: a briefing on the item, then the
   guidance, as one file; the skills as one plugin named `lenny`), and the command and credential
   with the tools the turn allows (Providers' `PrepareTurnQuery`; `READ_ONLY_TOOLS` until building
   lands).
3. `RunTurnWorkHandler` (work bus) starts it through the `TurnRunner` port and follows it: every
   second it reads the journal from the cursor (whole lines only), turns them into action lines
   (Providers' `DescribeProgressQuery`) and saves at most every two seconds; when the program has
   ended it reads the outcome (`ReadTurnQuery`), keeps tokens and limits, removes the turn's folder
   and publishes `TurnEnded`. A worker that restarts finds the turn running and goes on from the
   cursor. A turn longer than thirty minutes is given up.
4. `Infrastructure/Docker/DockerTurnRunner`: the turn's folder `/lenny/turns/turn-<id>/` is made by
   root; Lenny's files there are only readable by the agent; the journal, error output and exit
   code are the agent's to write. The program starts detached (`docker exec --detach`) as `agent`
   in the clone, its credential passed as one environment variable whose value only the Docker
   client holds.

`TryTurnHandler` (`lenny:runs:try`) takes the same steps for one question outside any item and
waits for the answer.

## Verified on sarge, 2026-11-27

Two real conversations on an item of Lenny's own project, through the web: the agent searched
the clone (its actions showing live), answered in 7 to 17 seconds, the second turn resumed the
first one's session, and each answer shows its tokens.

Earlier, with the first try:

A real turn in Lenny's own environment with a `claude setup-token` token: it followed a guide
and a skill written in Lenny and read the repository's README, in 7 seconds; it reported its
tokens per model and the weekly limit; it left no turn files behind and the token is in no file
in the container. The session's own files stay in the agent's home volume, so a later turn can
resume it.

## Tests

`tests/Runs/Application/TryingATurnTest` (instructions arrive as files, the turn only reads, the
credential is never in the command, the limits are kept), and the conversation tests in
`tests/Conversations`.
