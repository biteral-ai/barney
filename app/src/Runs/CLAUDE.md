# Runs

The turns of Lenny's agents: one run of the provider's program in a project's environment, with
its instructions, its tools, its tokens and the limits it reported. Only the first piece exists:
a read-only turn outside any item. Item conversations, the journal followed with a cursor, the
ledger and the worker come with the Conversations slice
(`docs/decisions/2026-11-27-building-on-project-containers.md`).

## How a turn runs

`TryTurnHandler` takes the steps every turn will take:

1. Where the project runs: Environments' `EnvironmentTargetQuery` (host, container, clone,
   provider; the repository must be cloned).
2. What Lenny gives it: Instructions' `InstructionSetQuery`. The guidance becomes
   `instructions.md`; the skills become one plugin named `lenny` (`plugin/.claude-plugin/plugin.json`
   and `plugin/skills/<name>/SKILL.md`).
3. The command and credential: Providers' `PrepareTurnQuery`, with the tools the turn allows
   (`READ_ONLY_TOOLS`: Read, Grep, Glob, Skill).
4. Run it: the `TurnRunner` port; `Infrastructure/Docker/DockerTurnRunner` writes the files to
   `/lenny/turns/<turn>/` as root (the agent can read them, not change them), runs the program as
   `agent` in the clone with the credential as one environment variable whose value only the
   Docker client holds (`--env NAME`), and removes the folder afterwards whatever happened.
5. Read the outcome (Providers' `ReadTurnQuery`) and keep the limits (`ReportLimitsCommand`).

Console: `lenny:runs:try <project> "<question>"`.

## Verified on sarge, 2026-11-27

A real turn in Lenny's own environment with a `claude setup-token` token: it followed a guide
and a skill written in Lenny and read the repository's README, in 7 seconds; it reported its
tokens per model and the weekly limit; it left no turn files behind and the token is in no file
in the container. The session's own files stay in the agent's home volume, so a later turn can
resume it.

## Tests

`tests/Runs/Application/TryingATurnTest` (instructions arrive as files, the turn only reads, the
credential is never in the command, the limits are kept).
