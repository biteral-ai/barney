# Interface components

The interface is built only from these (CLAUDE.md, rules 15 and 16). Template-only components live
here; a component that needs data has a PHP class in its context's `Presentation/Twig` and its
template under a folder named after the context. A component's own styles, when Tabler lacks
something, are in `assets/styles/components/<name>.css`; its behaviour in
`assets/controllers/<name>_controller.js`.

| Component | Purpose | Props | When to use, when not |
|---|---|---|---|
| `Window` | The desktop-like frame of a screen; remembers which panels are minimized (`window_controller.js`, `window.css`) | none | Every screen inside the app. Not for pages outside it (the no-project page) |
| `Window:Panel` | One column of the window; `.whenOpen` content hides and `.whenMinimized` content shows while minimized | `name` (rail, list, main, facts), `surface` | Each of a screen's columns |
| `Window:Toggle` | The button that minimizes or restores a panel | `panel`, `icon`, `label` | At the top of a minimizable panel |
| `Rail` | The navigation panel: brand, project selector, sections, colour switch, minimize | `active`, `needsYou` | First child of every `Window` |
| `Brand` | Lenny's mark and name, and a "dev" badge in development | `standalone` (centred, for pages outside the window) | The rail; pages outside the window |
| `Nav:Link` | One section in the navigation, with a count of what needs the person there | `route`, `icon`, `label`, `active`, `count` | Only inside `Rail` |
| `ThemeSwitch` | Cycles the colours: system, light, dark (`theme_controller.js`) | none | Only inside `Rail` |
| `EmptyState` | What a panel shows when it has nothing, and what to do about it (Tabler `empty`) | `icon`, `title`, `text` | Any empty list or panel. Not for errors |
| `Item:Group` | A titled group of the Inbox with its count; renders nothing when empty | `title`, `items`, `current` | The Inbox list |
| `Item:Row` | One item in a list: title, chip of what it asks, source, how long it waited | `item`, `current` | Inside `Item:Group` |
| `Item:Track` | The steps of an item's life, amber when it waits for the owner (`item-track.css`) | `item`, `track` | An open item's header |
| `Door` | The frame of a page outside the window: brand, a card with title and lead, the page's content; a `below` block for a line under the card | `title`, `lead` | Signing in, the second step, setting up access |
| `Field` | One labelled input with optional help; other attributes land on the input | `label`, `name`, `type`, `value`, `help`, `required` | Every form field |
| `Button` | A form's or page's main action; a link when given `href` | `label`, `wide`, `href` | The one main action of a form or page |
| `Notice` | A short message about what happened or what to mind (Tabler `alert`) | `text`, `tone` (danger, warning, success, info) | Above the content it concerns. Not for empty panels (`EmptyState`) |
| `CodeList` | Codes to copy or write down, fixed width, two per row | `codes` | Recovery codes |
| `QrCode` | A QR code, dark on white in every colour scheme so cameras read it | `src`, `alt`, `size` | Adding Lenny to an authenticator app |
| `Field:Area` | A labelled multi-line text field | `label`, `name`, `value`, `help`, `rows`, `required` | Long text: instructions, commands |
| `Field:Choice` | A labelled list to choose one from | `label`, `name`, `choices` (value to label), `value`, `help` | Choosing a host, a provider, a kind |
| `Steps` | A wizard's steps, done, current or to come (Tabler `steps`) | `steps` (list of `{label, state}`) | The top of a wizard |
| `CopyBlock` | Text to copy as it is, with a copy button (`copy_controller.js`) | `text`, `label` | Commands to run, keys to add, setup links |
| `Log` | A step's output, scrolled to its end (`log.css`, `scroll_end_controller.js`) | `text` | Following work on a host |
| `Settings:Frame` | The window of every Settings screen: rail, sections and the section's list (block `list`), main panel (content), facts (block `facts`) | `section`, `title` | Every Settings screen |
| `Settings:ListItem` | One entry of a Settings section's list, with an optional status dot | `href`, `title`, `line`, `status` (ok, busy, problem, waiting), `active` | Inside `Settings:Frame`'s list |
| `Access:Me` | Who is signed in, and the way out | none | Only inside `Rail` |
| `Conversations:Thread` | An item's conversation: messages, the agent's turn while it runs (refreshing itself), the box to write in | `projectId`, `itemId` | An open item's main panel |
| `Providers:WeeklyLimit` | Each provider's weekly use as a bar, with the even-pace mark (`weekly-limit.css`, `pace_controller.js`); amber when ahead of the pace | none | Only inside `Rail` |
| `Projects:ProjectSwitcher` | The project selector; posts at once (`autosubmit_controller.js`) | none | Only inside `Rail` |

A part of a page that must follow work on a host carries an `id` and `data-controller="refresh"` while the work runs (`refresh_controller.js`): it asks for the page again every two seconds and replaces itself, until the answer's copy no longer asks to be refreshed.
