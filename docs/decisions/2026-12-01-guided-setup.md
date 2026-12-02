# A project is set up by a wizard, then has settings

2026-12-01. Owner: the setup "is not entirely intuitive", "the 'Save and run the setup' button is
offered at the bottom of a long scroll, lifting the user out of the stepped setup process". The
draft approved that day is the specification (`barney-review-plan/setup-draft.html`).

## Decided

- **Until the project is ready, its page is the wizard and nothing else**: the steps, what the
  current one needs, its action. The tabs appear once it is ready (this replaces "the tabs show
  from Set up on" of `2026-12-01-project-tabs.md`).
- **What the setup needs is a list, each line with its own action** (`Need`): the setup command
  ("Change" unfolds the choice and the commands in place), the programs the commands call, each
  file the project needs (unfolded on its editor when the Compose file reads it, started from the
  repository's own template), a row that adds any other file.
- **A pane's one action sits in its foot, always in view** (`Page`'s `foot` block): "Run the
  setup" in the wizard, with what still stops it beside it and "Run it anyway"; "Save" for every
  settings form once ready. No form's main button sits at the end of a scroll.
- **A step that stopped says why** (`2026-12-01-saying-why.md`); its circle turns red; the list
  says which step stopped. **A running step has "Stop"**.
- **Once ready**: Start and Stop, a menu for the rest (fetch, setup again, rebuild), and four
  tabs: Dev environment, Private files (their own tab now), Services exposed, AI provider.
- **The part that refreshes while a step runs holds no form.** It is the step alone and the foot;
  while a step runs the needs are plain rows. When what the page is made of changed
  (`EnvironmentView::$stamp`), the whole page is loaded again.
- **One address per action** (`ProjectsController`, `ProjectStepsController`,
  `ProjectSettingsController`, sharing `ProjectPage`), where one method chose among seven by a
  posted word.
- **What can show or replace a private file asks who the person is** (owner's decision 5 of the
  review): replacing one, removing one, and changing the commands of a project that keeps some.
  The form that adds a file never replaces one. Trusting a work host's key asks too.

Pinned by `DevEnvironmentTest`, `PrivateFilesTest` (mutation-checked on each confirmation),
`PreparingAHostTest`, `EveryFormNeedsItsTokenTest` (it reads the router).
