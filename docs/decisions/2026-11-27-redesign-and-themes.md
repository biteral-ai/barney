# A quieter layout, and themes chosen in Settings

Decided 2026-11-27, after the owner found the page header unneeded, the colours plain, the colour
button out of place in the sidebar and the box to write in wrong. It refines
`2026-11-27-tabler-layout.md`, which still holds except for its page header and its colour entry.
The Inbox, the folding panes and the facts on every screen were later replaced:
`2026-11-27-jobs-and-the-left-column.md`.

- **No page header.** Each of the three columns has its own header: the list's title, its actions
  and the button hiding it; the main column headed by what it shows (a Settings entry's name, an
  item's title with its phases); the facts' title and the button hiding them. A hidden column
  shrinks to a thin strip that brings it back.
- **The sheet.** The sidebar sits on the page's background; the three columns are one rounded
  sheet on the surface colour beside it, without shadows.
- **Lists are Lenny's rows** (`rows.css`): a mark, the title on two lines at most, a coloured dot
  and a line under it, the open one tinted with the accent. An item's phases are a row of bars
  (`phases.css`).
- **The conversation** reads as a document: the person's messages as bubbles on the right, Lenny's
  as text with its mark, what it read folded above the answer, the cost under it. The box to write
  in grows with its text; Enter sends, Shift+Enter starts a new line.
- **Themes are a setting** (Settings, Appearance; also from the menu of who is signed in), not a
  sidebar button. A theme is a family of colours, not only an accent: Iris, Lenny's own (an indigo
  accent on near-neutral greys), the owner's pick of three drafts; GitHub and Solarized, light and
  dark; Dracula and Nord, which exist only dark, so choosing one of them sets dark. Light, dark or
  follow the system is chosen apart from the theme.
- **How a theme is made.** Every theme sets the same variables, Tabler's own (primary, body,
  surfaces, borders, muted text, the sidebar's) and five of Lenny's (`--lenny-accent-soft`,
  `--lenny-faint`, `--lenny-hover`, `--lenny-waiting`, `--lenny-waiting-soft`), on
  `html[data-lenny-theme="<name>"][data-bs-theme="<side>"]` in `assets/styles/themes.css`.
  Components use only variables, so a new theme is one more block there and one more entry in
  `AppearanceController::THEMES` and the inline script of `base.html.twig`.
- **Remembered by the browser** for now (`lenny.theme`, `lenny.mode`), applied by an inline
  script before the page draws so nothing flashes; it moves to the account once accounts keep
  preferences.
