# A live dashboard of the installation

Asked by the owner, 2026-11-29: a page that shows, live, Barney in the middle, the AI providers it
uses, and each project with the containers running in its environment, with their activity, memory
and inference, animated as projects, containers and turns come and go. Mainly a drawing, not
charts and number grids (which may come later).

## The draft

An animated draft with simulated data was shown to the owner and approved ("looks astounding"):
providers on the left with their tokens a minute and weekly limit, Barney as the filled cell of
its mark with its workers around it, the work host framing its projects, each project's job and
the agent's current action, each container a cell that fills with its memory and brightens with
its CPU, lines carrying moving dots in the provider's colour while a turn runs, amber only for
"this needs you". It fills the page's main sheet; the left column stays.

## In four phases

1. **The sampler** (built): what every project's containers use, read all the time, never on a
   page's request (`app/src/Environments/CLAUDE.md`, "Figures"). Kept in a file the sampler
   replaces every two seconds, with an hour of each project's total; not in SQLite, whose one
   writer it would keep busy.
2. A read-only query that puts the picture together from the contexts' own queries: providers
   and their limits, Barney's workers and queues, hosts, projects, containers, running turns.
3. Delivery to the browser, live.
4. The page: one component and one Stimulus controller drawing the SVG with the theme's colours.

## Still the owner's to decide

Where the page lives (proposed: the page Barney opens on, reached from the logo and an entry
above the project), whether history longer than an hour is kept (a table and its pruning), and
how phase 3 delivers (proposed: FrankenPHP's Mercure hub, one stream of snapshots and events;
polling every two seconds is simpler but late).
