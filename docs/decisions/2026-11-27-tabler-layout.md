# The interface on Tabler's own layout

Decided 2026-11-27, after the owner found the interface plainer than Tabler's demos: every screen
now uses Tabler's markup as its demos do (`preview.tabler.io`, layout-vertical, settings, chat,
sign-in), instead of a hand-made window. It replaces the window described in
`2026-11-27-interface.md`; what that record says about minimizable panels still holds. Its page
header and its colour entry were later replaced: `2026-11-27-redesign-and-themes.md`.

- **Tabler's vertical sidebar** (`navbar-vertical`): brand, the project, the Inbox with its count,
  Settings opening in place to its sections (projects, hosts, AI providers, instructions, people),
  the week's use of each provider, the colours, who is signed in with a menu to sign out. It folds
  to icons with Tabler's own control (and the key `\`), which Tabler remembers; it opens again
  while hovered.
- **Tabler's page header** with a pretitle, the title and the page's actions.
- **One card filling the window** with three columns, the list, the main content and the facts,
  each with Tabler's card header and a body scrolling on its own. The list and facts columns hide
  from the header (or the keys `[` and `]`), remembered by the browser.
- **Tabler's components where they exist**: list rows with avatars, the chat's bubbles for
  conversations, data grids for facts, steps for wizards and an item's phases, the sign-in card.
- **Tabler's script** is loaded for dropdowns, the sidebar and collapses.

Lenny's own CSS is left with what Tabler has no component for: the body filling the window, the
conversation filling its column, a step's output, and the weekly bar's even-pace mark.
