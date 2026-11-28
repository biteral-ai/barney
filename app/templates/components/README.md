# Interface components

The interface is built only from these (CLAUDE.md, rules 15 and 16). Template-only components live
here; a component that needs data has a PHP class in its context's `Presentation/Twig` and its
template under a folder named after the context. A component's own styles, when Tabler lacks
something, are in `assets/styles/components/<name>.css`; its behaviour in
`assets/controllers/<name>_controller.js`.

| Component | Purpose | Props | When to use, when not |
|---|---|---|---|
| `Page` | The window of every screen inside Barney, as a desktop app's: `Sidebar`, then one sheet filling the rest of the window in fixed panes that scroll on their own: a list pane only when the page gives block `list` (`listTitle`, block `actions`), the main pane headed by `title`, and a details pane only when block `details` renders something (facts about what the main pane shows, never help). Also holds `Projects:Manager` and `Dialogs` (`workspace.css`, `dialog_controller.js`) | `title`, `active`, `listTitle`, `openJob` (the open job's id, marked in the list), `heading` (false when the content draws its own heading, as a job does) | Every screen inside Barney. Inside the main pane, Tabler's `card-header`, `card-body workspaceScroll`, `card-footer` |
| `Sidebar` | The left column, Tabler's `navbar-vertical`, always open: brand, `Projects:Header`, `Jobs:List`, and at the bottom Settings opening in place to the sections every project shares, the week's use, who is signed in (`sidebar.css`) | `active` (`jobs` or `settings.<section>`), `openJob` | Only inside `Page` |
| `Brand` | Barney's logo (the name in Sora and the comb, `assets/icons/barney/logo.svg`, inline: the name in the text's colour, the comb in the accent; `brand.css`), and a "dev" badge in development | `standalone` (larger and centred, with "A Biteral project", for pages outside Barney's frame) | `Sidebar`; `Door` |
| `Door` | The frame of a page outside Barney's frame, after Tabler's sign-in page: brand, `card card-md` with title and lead, the content (its main button in a `form-footer`), block `below` | `title`, `lead` | Signing in, the second step, setting up access |
| `EmptyState` | What a column shows when it has nothing, and what to do about it (Tabler `empty`) | `icon`, `title`, `text` | Any empty list or column. Not for errors |
| `Facts` | Facts one per row, the label on the left on one line, the value on the right; empty values left out | `facts` (label to value) | Facts columns |
| `Field` | One labelled input with optional help; other attributes land on the input | `label`, `name`, `type`, `value`, `help`, `required` | Every form field |
| `Field:Area` | A labelled multi-line text field | `label`, `name`, `value`, `help`, `rows`, `required` | Long text: instructions, commands |
| `Field:Choice` | A labelled list to choose one from | `label`, `name`, `choices` (value to label), `value`, `help` | Choosing a host, a provider, a kind |
| `Button` | A form's or page's main action; a link when given `href` | `label`, `wide`, `href` | The one main action of a form or page |
| `IconButton` | A button that is only an icon, quiet until hovered, its label as tooltip and for screen readers (`icon-button.css`); readable on any row tint in every theme | `icon`, `label`, `size` (`small` 1.75rem beside a heading, `tiny` 1.5rem inside a row); other attributes land on the button | Small actions beside something: a row's or folder's "...", the project's switch, renaming a job. Not for a form's main action (`Button`) |
| `Notice` | A short message about what happened or what to mind (Tabler `alert`) | `text`, `tone` (danger, warning, success, info) | Above the content it concerns. Not for empty columns (`EmptyState`) |
| `CodeList` | Codes to copy or write down, fixed width, two per row | `codes` | Recovery codes |
| `QrCode` | A QR code, dark on white in every colour scheme so cameras read it | `src`, `alt`, `size` | Adding Barney to an authenticator app |
| `Steps` | A wizard's steps, done, current or to come (Tabler `steps`) | `steps` (list of `{label, state}`) | The top of a wizard |
| `CopyBlock` | Text to copy as it is, with a copy button (`copy_controller.js`) | `text`, `label` | Commands to run, keys to add, setup links |
| `Log` | A step's output, scrolled to its end (`log.css`, `scroll_end_controller.js`) | `text` | Following work on a host |
| `Jobs:List` | The current project's jobs in the left column: "New job", the folders (each opening in place, with its "..." to rename or remove it), the jobs in no folder, then "Archived"; the latest activity first | `current` (the open job's id) | Only inside `Sidebar` |
| `Jobs:Row` | One job on one line, as a desktop app's sidebar: its title (`Jobs:Title`) fading out at its end, a dot while it waits for the person (amber) or Barney works (the accent, pulsing), what it asks in its tooltip; on hover, focus or while open, "..." over its end: rename, move to a folder, archive or bring back, delete. Refreshes itself while it waits for its title or Barney works (`rows.css`) | `job`, `current`, `folders`, `token`, `back` | Inside `Jobs:List` |
| `Jobs:Title` | A job's title, or an animated placeholder while it is being named (still under reduced motion) | `title` | Wherever a job's title shows |
| `Jobs:Track` | The phases of a job's life as a row of bars, amber when it waits for the person (`phases.css`); hidden on a phone | `job`, `track` | A job's header |
| `Dialogs` | The two dialogs every screen shares (Tabler `modal`), filled by the button that opens them (`data-bs-toggle="modal"` and `data-action="dialog#name"` or `dialog#confirm`, with `url`, `title`, `label`, `value` or `text`, `action` params): one asks for a name, one confirms what cannot be undone (`dialog_controller.js`) | `token` | Only inside `Page`; a button anywhere opens them |
| `Settings:ListItem` | One entry of a Settings section's list: a status dot, title, a line under it (`rows.css`) | `href`, `title`, `line`, `status` (ok, busy, problem, waiting), `active` | A Settings section's list |
| `Access:Me` | Who is signed in, the left column's last entry, opening upwards to Appearance and to sign out | none | Only inside `Sidebar` |
| `Projects:Header` | The current project at the top of the left column: its name, a button opening `Projects:Manager`, and "..." with the project's own settings (environment, instructions) | none | Only inside `Sidebar` |
| `Projects:Manager` | The projects manager, a dialog (Tabler `modal`): every project as a row that opens it at once, the current one marked; then adding a project. A project's settings are not here but in `Projects:Header`'s "..." | none | Only inside `Page` |
| `Conversations:Thread` | A job's conversation: the person's messages as bubbles, Barney's as text with its mark, what it read folded above, the answer as Markdown and its cost under it; the turn while it runs (refreshing itself); the box to write in, Enter to send and Shift+Enter for a new line (`conversation.css`, `composer_controller.js`) | `projectId`, `jobId` | An open job's main column |
| `Providers:WeeklyLimit` | Each provider's weekly use as a bar, with the even-pace mark (`weekly-limit.css`, `pace_controller.js`); amber when ahead of the pace | none | Only inside `Sidebar` |
| `Runs:JobCost` | A job's turns and tokens so far, as facts, and each turn as a bar against the largest | `projectId`, `jobId` | An open job's facts |

The look is a theme (`assets/styles/themes.css`): Tabler's own variables, and a few of Barney's (`--barney-accent-soft`, `--barney-faint`, `--barney-hover`, `--barney-waiting`, `--barney-waiting-soft`), set per theme and side on `html[data-barney-theme][data-bs-theme]`. A component's stylesheet uses only these variables, never a colour of its own, so every theme reaches it. Rows of a list are `rows.css` (`barneyRows`, `barneyRow`, `barneyDot`).

A part of a page that must follow work on a host carries an `id` and `data-controller="refresh"` while the work runs (`refresh_controller.js`): it asks for the page again every two seconds and replaces itself, until the answer's copy no longer asks to be refreshed.
