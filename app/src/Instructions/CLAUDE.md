# Instructions

The guides, rules and skills written in Barney and given to the agents, for every project (global)
or for one (owner, 2026-11-27). They come on top of what each repository holds itself (its
`CLAUDE.md` and `.claude/`, which the agent reads as a person working there would).

## The model

- **`Domain/Instruction/Instruction`**: scope (a project, or null for global), kind
  (`InstructionKind`: guide, rule, skill), name (lowercase words joined by dashes, unique within
  scope and kind), description (needed for a skill: it is how the agent decides to load it), the
  text, and when it was last written.
- **What a turn gets** (`InstructionSetQuery`): one guidance text, the global rules and guides
  first and then the project's, each part titled with where it comes from; and the skills, a
  project's skill replacing a global one of the same name. Another project's files are never in
  it.
- Rules are always in force. Rules scoped to some paths stay in the repository's own
  `.claude/rules/`: Claude Code's plugins have no place for rules (tested 2026-11-27).

## Where things are

- **`Application`**: `WriteInstructionCommand` (writes or replaces), `RemoveInstructionCommand`,
  `InstructionSetQuery` (answers `InstructionSetView`: guidance and `SkillView`s, each able to
  render its `SKILL.md`), `ListInstructionsQuery`. `Scopes` turns `global` or a project's key into
  the project.
- **Console**: `barney:instructions:write <scope> <kind> <name> [--description]` (text on standard
  input), `barney:instructions:list <scope>`, `barney:instructions:remove <scope> <kind> <name>`.
- Table `instructions_instruction`. SQLite treats two nulls as different in a unique index, so
  the one-name rule for globals is kept by looking the file up before adding it.
- **Settings, Instructions** (`Presentation/Http/InstructionsController`): choose every project or
  one, list its files, write, edit and remove them. It opens on its empty state; the editor shows
  for a chosen file, for a new one (`/settings/new/instructions`, posting to the section itself)
  and after a refused write.

## Not here yet

Plugins as whole folders (from a marketplace or written in Barney): only skills travel as Barney's
one generated plugin for now.

## Tests

`tests/Instructions/Application/InstructionSetTest` (globals then the project's, never another
project's; project skills replace global ones; a skill needs a description).
- **A project removed** (Projects' `ProjectRemoved`, `Application/Event/ProjectRemovedHandler`)
  takes its own instructions (the global ones stay) with it. Pinned by `tests/Settings/RemovingTest`.
