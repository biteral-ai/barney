# Gemini through opencode, the second provider

Decided by the owner, 2026-11-29: Barney can run turns with Google's Gemini 4 Neon. The program
that drives it is **opencode** (open source, already named as a later provider in
`2026-11-27-providers.md`), chosen over the two Google programs:

- **Gemini CLI** was replaced by the Antigravity CLI on 2026-06-18 (its documentation says so),
  is "not optimized for Gemini 4", and lists no Neon model.
- **Antigravity CLI** runs headless only on a login made once interactively and cached (no key in
  an environment variable), and a reported bug (its issue #548) has tool calls that need an
  approval stall in headless mode.

opencode's model catalog has `google/gemini-4-neon` (released 2026-11-18, $3 / $15 per million
input / output tokens); it reads the key from `GEMINI_API_KEY`.

## What was decided

- **A provider kind names the program and whose models it drives**: `opencode-google`. A program
  that drives several companies' models takes a different credential for each, so the kind
  carries both. The model is stored without the `google/` prefix (`gemini-4-neon`, the default when
  none is set); the adapter adds it.
- **Paid with a Google AI Studio API key only**, billed per token. There is no subscription to
  draw from, so no usage limits are reported and Settings promises none
  (`AgentProgram::reportsLimits()`). A subscription token is refused when it is stored
  (`AgentProgram::credentialKinds()`), since it would fail every turn.
- **Version 1.19.6 is pinned**, the x64 "baseline" build (any x86-64 processor), checked in the
  image against the SHA-256 digest GitHub publishes for the file. opencode 2 exists and changes the
  configuration's format; moving to it is a change of this adapter, not a version bump.
- **The provider contract no longer names Claude Code's tools or plugin layout.** A turn asks for
  `ToolAccess::ReadOnly` or `ToolAccess::None`; Barney writes its guidance (`instructions.md`)
  and skills (`skills/<name>/SKILL.md`, the Agent Skills layout both programs read) in the turn's
  folder, and each adapter adds what its program needs to find them (`turnFiles()`): Claude Code a
  plugin manifest that makes the folder its plugin, opencode nothing.
- **A turn's whole opencode configuration is Barney's**, given as `OPENCODE_CONFIG_CONTENT`, which
  opencode merges after the repository's own configuration. Its permissions deny everything first
  and then allow reading, searching, listing and the skills (opencode keeps the last rule that
  matches), both at the top level and on the `barney` agent every turn runs as, so neither a
  repository's rules nor another agent's can widen them. Reading outside the clone is allowed only
  in the turn's folder. A permission opencode would ask for is refused in `opencode run`, never
  waited on.
- **No effort switch yet**: opencode names a model's reasoning levels per model (`--variant`), and
  Neon's are not documented.

## Known limits

- As foreseen in `2026-11-27-providers.md`, Claude Code's deny rules and hooks do not exist here.
  The protection rests on the runner's unix user holding no production credentials, and on
  opencode's own permissions as above.
- The repository's instructions reach the agent the way opencode reads them: the nearest
  `AGENTS.md`, or `CLAUDE.md` where there is none. Claude Code's per-folder `CLAUDE.md` files read
  on demand, its rules and its hooks are Claude Code's alone.
- How opencode was read: its 1.19.6 source (the `run` command's events, the message parts' token
  fields, the configuration's merge order, skills and instructions discovery) and the models.dev
  catalog, on 2026-11-29. No real turn has run yet; the first one is the check.
