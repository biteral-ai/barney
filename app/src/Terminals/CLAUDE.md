# Terminals

The terminal logs panel: what runs on the work hosts (today, each project's environment steps:
build, clone, setup, start), as a tab per source across the foot of every screen. Decision:
`docs/decisions/2026-12-01-terminal-logs-panel.md`.

- **It only reads and owns nothing**: no Domain, no Infrastructure, no table.
  `Application/Query/TerminalsHandler` answers `TerminalsQuery` with a `TerminalsView` of
  `Terminal`s, built from Environments' `ListEnvironmentOutputsQuery` (the last step of each
  environment: its output, when it started, last printed, whether it runs or failed) and Projects'
  `ListProjectsQuery` (names, order). A terminal's `key` names its source (`project:<key>`), `run`
  tells one step from the next, `state` is running, done or failed, `version` is a hash of its
  text. A source that never printed anything is left out. A new source is one more loop in the
  handler, with the context that owns it answering a query of its own.
- **`Presentation/Http/TerminalsController`**: `GET /terminals/live` (JSON, `TerminalsJson`), asked
  every `POLL_SECONDS` while the browser tab is shown. `known[<key>]=<version>` names what the panel
  holds; those terminals come with `text: null`. Keys and versions not of their shape are ignored.
- **`Presentation/Twig/Panel`** (`<twig:Terminals:Panel />`, in `Page`;
  `templates/components/Terminals/Panel.html.twig`, `assets/controllers/terminals_controller.js`,
  `assets/styles/components/terminals.css`): the panel, a rounded sheet of its own under the
  page's sheet, its output light on dark in every theme (`--barney-terminal-*`). Not rendered on a
  part's refresh (`X-Requested-With: refresh`). The script draws the tabs from the template's
  `<template>`: a tab shows unless closed during the same run; output in a tab not shown puts a
  dot on it; Follow (shown only unfolded) shows the tab that got output last; it folds to its bar, and a step the
  browser has not seen start unfolds it on that step's tab; the
  text is drawn as a terminal would (carriage returns, no colour codes) and stays at its end unless
  scrolled up. The person's choices live in the browser (`barney.terminals`). Texts `terminals.*`.
  Where the panel sits is Page's layout (`assets/controllers/layout_controller.js`, kept in
  `barney.layout`; `docs/decisions/2026-12-01-panels.md`): at the bottom or on the right of the
  page's sheet (the button on its bar), sized by its first edge (`PaneEdge`), or hidden for good
  from Settings, Appearance, in which case only `Terminals:Show` brings it up, for that page.
- **`Presentation/Twig/Show`** (`<twig:Terminals:Show project="..." />`,
  `templates/components/Terminals/Show.html.twig`, `assets/controllers/terminal_show_controller.js`):
  "Show output" on a project's page, the way back to a tab once closed (with every tab closed the
  panel is hidden, and the page no longer shows the output itself). It sends `terminals:show` on
  the window with the terminal's key (`Terminal::keyOfProject()`, the one place that key is made);
  the panel opens that tab again, selects it and unfolds. The page shows it while the environment
  runs a step or has printed something, the same rule as the handler's.

## Tests

`tests/Terminals/TerminalsTest` (a stranger gets nothing; a project's step output under the
project's name, running, then done or failed; a project that never ran a step has no terminal; a
text the panel holds is not sent again, a changed one is; mutation-checked).
