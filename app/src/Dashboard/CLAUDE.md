# Dashboard

The whole installation, live, as one picture: Barney's start page (`/`, with no project chosen)
and `/dashboard` (keeping the one chosen): Barney in the middle, the AI
providers on its left, each work host on its right framing its projects, each project with its
agent's turn and the containers running in its environment. Decision:
`docs/decisions/2026-11-29-dashboard.md`.

- **It only reads and owns nothing**: no Domain, no Infrastructure, no table.
  `Application/Query/DashboardHandler` answers `DashboardQuery` with a `DashboardView` built from
  the other contexts' own queries: projects, each one's jobs waiting for the person (Jobs),
  environments and their containers' figures (Environments' `ContainerFiguresQuery`, the
  sampler's), hosts, providers with their weekly limits (a subscription) or their spending this month and
  today (an API key), the agents' turns open and the ones that
  ended in the last 24 hours (Runs' `TurnActivityQuery`), whether a bucket is connected.
- **Tokens** are counted when a turn ends (a provider reports them only then), per provider in
  24 one-hour buckets and per project. "Live" tokens a minute cannot be shown honestly; the dots
  on the map show turns running, not tokens.
- **Old figures are never shown as current**: when the sampler has not saved in 15 seconds, each
  project's `figures` is null and the page says the sampler is not running.
- **`Presentation/Http/DashboardController`**: the page, and `/dashboard/live`, the same picture as
  JSON (`DashboardJson`: Unix times, the server's `now`, addresses made there), asked every
  `POLL_SECONDS` while the tab is shown. Polled, not pushed: see the controller's comment.
- **The page** (`templates/dashboard/show.html.twig`, `assets/controllers/dashboard_controller.js`,
  `assets/styles/components/dashboard.css`): no heading of its own; one SVG, one unit to a pixel at the sheet's width,
  drawn by the script and moved towards each new answer (what appears grows in, what goes shrinks
  out, what moves glides); dots run from a provider through Barney to the project while its agent
  answers; reduced motion: no dots, no easing. On opening nothing moves: the map is drawn where it
  belongs once the page has settled (fonts, first size); only later changes ease. A project's
  picture is a hexagon, as everywhere. A project is a panel with chamfered corners; each
  of its containers a meter of 10 x 10 boxes and nothing around it, one column per reading of
  the sampler's last ten (`recent`, two seconds apart, the newest on the right, so it moves left):
  a box lit per tenth of a processor, under it the memory in cyan, a box per tenth of the
  container's own limit or per 100 MB without one, in the boxes the CPU leaves; the others faint; its name red when its memory
  nears its limit. Every colour is a theme token: the accent for
  Claude, teal for Gemini, cyan for memory, the waiting colour only for "needs you", red only for a container near its memory
  limit. Clicking a project chooses it (Projects' `projects_choose` form, `then=dashboard`) and
  comes back, the chosen one outlined in the accent; a provider or a host opens its settings.
  The totals (agents working, containers, memory, tokens) are a line on the sheet's
  foot that stays while the map scrolls. The texts the script draws are `dashboard.js.*`. The logo opens `/`, the Dashboard entry of the
  left column `/dashboard`.

## First steps and the welcome

- **`Application/Query/FirstStepsQuery`** (`FirstStepsHandler`, `FirstStepsView`, `FirstStep`): the
  least that makes a project work, as five steps done by what exists, in any order: a work host
  whose check passed, an AI provider, a project, its environment ready with a provider, a job. The
  first not done is the current one, with a `situation` for its hint (a host added but not prepared
  yet, or whose check failed; a
  project being prepared, failed, or ready with no provider). Once any job exists there are no
  steps (it asks only for the projects and their job lists until it finds one).
- **`Presentation/Twig/FirstSteps`** (`<twig:Dashboard:FirstSteps />`,
  `templates/components/Dashboard/FirstSteps.html.twig`, `first-steps.css`): the left column's first
  block on every page until then, headed "Setup steps"; numbered, the current step open with what to do and where its
  button is (its title a link there; the last one chooses the ready project and opens a new job),
  done ones folded to a tick. Texts `first_steps.*`.
- **`Presentation/Twig/SetupInProgressExtension`**: `setup_in_progress()` for templates; while it is
  true a PictureField without a bucket is left out (owner, 2026-11-30: a new installation's forms
  stay simple).
- **The welcome** (`Presentation/Twig/Welcome`, `<twig:Dashboard:Welcome />`): while the setup steps
  show, the dashboard draws no map; it shows Barney's mark, what the open step asks and its button
  (the same step and link as the left column, `FirstStepLinks`), `dashboard.welcome.<step>.*`.

## Tests

`tests/Dashboard/DashboardTest` (a stranger gets nothing; a turn shown only in its project, under
its job's title, with its last action; tokens of the last day only, per project; old figures not
shown; the root with no project chosen, a project chosen on the map chosen and back to it;
mutation-checked); `tests/Dashboard/FirstStepsTest` (the welcome; each step done by what exists, a host
only once checked, a project only ready with a provider; the steps gone once a job exists;
mutation-checked).
