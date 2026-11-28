# A design pass: flatter, calmer, easier to read

Decided 2026-11-28 by the owner, after a review of every screen in light and dark ("fix all").

- **Buttons are flat**: one solid colour, no gradient, bevel or shadow.
- **Code has its own typeface**, JetBrains Mono (SIL Open Font License, self-hosted), instead of
  whatever fixed-width face the system has.
- **Long facts go under their label** (an address, a fingerprint, a checksum), in the code
  typeface when they are one unbroken string, with a copy button. Short ones stay on one line.
- **A finished setup is not a wizard any more**: the steps show only while something is left to
  do, and a standing state (a host that works, an environment that is ready, a stored credential)
  is one quiet line with a dot (`Status`), not a green box. Boxes (`Notice`) are for what just
  happened or what to mind.
- **A picture is changed in one step**: one button, the file sent as soon as it is chosen.
- **Small labels are sentences**, never capitals: table headings, a column's section labels,
  a menu's heading.
- **The details' heading is a label**, so the main pane's title leads.
- **An input is as wide as what it holds**: a reading width by default, short for a number, a
  region or a version, wide for a long address; never the whole pane.
- **Notices keep the text's colour** on the tone's tint (green on green was hard to read), and
  initials in small avatars are heavier, in the text's colour.
- **The week's use in the left column** is a few plain lines, no card.
- **Menus fade in and rows change tint over a tenth of a second**, not under reduced motion.
- **Forms are compact and laid out in parts** (owner, same day: "more compact", "sections and
  inputs visually ordered"): controls 2.125rem tall with small labels; a form is made of
  `Form:Section`s (title and one line at the left where the pane is wide, above where it is
  narrow, a hairline between them), related fields share a `Form:Row`, buttons sit in
  `Form:Actions`.
- **Details are a small framed table, with badges** (owner: "badges, labels, a grid or even a
  visually stylized table"): `Facts` draws one fact per row in a rounded frame; a state is a
  `Badge` in the state's colours (waiting amber, running green, the phase in the accent), code is
  in the code typeface.
- **Screens say little** (owner: "remove redundant or too verbose help texts, note that as a
  global rule"): CLAUDE.md rule 19. Every help text and lead was cut to what the person needs.
- **The left column is made of blocks and folds into a rail** (owner: "making the entire column
  collapsible into a simplified version with only icons and badges, and also putting each area in
  its own rounded-corners block"): the project, the jobs, Settings, the week's use and the person
  are each a rounded block on the page's tone. A button beside the logo folds the column to a rail
  where each block keeps its place as icons: the jobs' icon carries the number that wait for the
  person. Pointing at the rail unfolds the whole column over the page, with no menus of their own
  in the rail (owner: "when hovering the collapsed column, it uncollapses"); folding, unfolding and
  this peek slide over a fifth of a second, not under reduced motion. The choice is remembered by the browser. This replaces "the
  left column, always open" of `2026-11-27-jobs-and-the-left-column.md`.

- **Jobs are dragged into and out of folders** (owner): onto a folder, or onto "Jobs" or the
  jobs in no folder to take one out; the row's "Move to folder" menu stays for the keyboard.
- **The left column is on the page's tone in every theme**: Tabler set the navbar's colour on the
  navbar itself, to the sheet's white, so the gap between the column and the sheet did not show.

- **The conversations' typeface is a choice in Settings, Appearance** (owner), Atkinson Hyperlegible
  (Next, the interface's own) by default, then Geist (the logo's), Inter, IBM Plex Sans, Source
  Serif 4 and Literata: the most legible sans, the logo's, a neutral screen sans, a technical one,
  and two serifs for long answers. Per browser like
  the theme; each card shows a line set in its font.

Where: `app/assets/styles/base.css` (Tabler's parts, once for every theme) and the components
(`app/templates/components/README.md`).
