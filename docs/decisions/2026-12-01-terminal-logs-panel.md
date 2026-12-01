# A terminal logs panel under every screen

Asked by the owner, 2026-12-01: what runs in a project's container or on a host over SSH ("the
output of the last step" and the like) appears in a "terminal logs" panel across the foot of the
sheet, under the main pane. When output starts, a tab titled with the project's (or the host's,
or the appropriate) name opens and shows it as it arrives; a tab not shown that gets output carries
a badge; a "Follow" switch at the panel's top right shows whichever tab got output last. The
project's page stops showing the output itself: "Output of the last step" and the log under a
running step are gone in favour of the panel (owner, same day). The panel is its own rounded sheet under the
page's sheet, on the desktop's grey; it folds to its bar and unfolds by itself when something
important starts (setting up a project); its output is a dark terminal's (owner, same day).

## What was decided while building

- **A context that only reads, `Terminals`** (`app/src/Terminals/CLAUDE.md`), like the dashboard:
  it puts the terminals together from the other contexts' own queries (each environment's last
  step, Environments' `ListEnvironmentOutputsQuery`; the project's name, Projects). Another source
  (a host's check, a backup) is a terminal more in its handler, with no change to the panel.
- **Delivery: polling** `/terminals/live` every two seconds while the browser tab is shown, for the
  dashboard's reasons (`2026-11-29-dashboard.md`): the worker saves a step's output at most every
  two seconds, so a push would be no sooner. Each answer names every terminal with a hash of its
  text; the text comes only when the hash differs from the one the panel sent, so an unchanged
  terminal costs a few bytes. A hash, not the length: what is kept is the output's last 20,000
  characters, whose length stops changing once full.
- **Which tabs show**: every source that has printed something, unless the person closed its tab
  during that same run; a step started again opens it again. With no tab to show the panel is
  hidden. A closed tab comes back from its project's page: "Show output", beside the step, opens
  it again and unfolds the panel on it (owner, same day: closing the last tab left no way back,
  since the page no longer shows the output itself). What the person chose (closed tabs, the tab shown, what they have seen, Follow) is a
  per-browser convenience kept in `localStorage` (`barney.terminals`); a browser seeing the panel
  for the first time starts with nothing marked new. Follow starts off.
- **Drawn as a terminal draws it**: a carriage return starts its line again, so a progress line
  (`git clone --progress`, a build) ends as its last state; colour and cursor codes are left out.
- **Folding**: folded, only the bar of tabs shows (their badges included). A step the browser has
  not seen start unfolds it on that step's tab, whatever Follow says: every environment step
  (build, clone, setup, start) counts as important. A browser seeing the panel for the first time
  starts folded. Remembered with the rest of the person's choices.
- **Dark in every theme**: the output is light on near-black whatever the theme, as a terminal is;
  its colours are tokens of their own (`--barney-terminal-*` in `themes.css`), not a theme's.
- **One panel for every screen**, in `Page`, so a step started on a project's page goes on showing
  while the person works elsewhere. A part's refresh (`refresh_controller.js`) leaves it out.
- **The `Log` component is removed**: the panel was its only use.
