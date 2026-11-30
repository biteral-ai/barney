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

## In four phases, all built

1. **The sampler**: what every project's containers use, read all the time, never on a
   page's request (`app/src/Environments/CLAUDE.md`, "Figures"). Kept in a file the sampler
   replaces every two seconds, with an hour of each project's total; not in SQLite, whose one
   writer it would keep busy.
2. **A context that only reads**, `Dashboard` (`app/src/Dashboard/CLAUDE.md`), putting the picture
   together from the other contexts' own queries.
3. **Delivery: polling** `/dashboard/live` every two seconds while the tab is shown. Mercure was
   proposed first; chosen against it when building (the owner had said to build every phase
   without stopping): the figures change only when the sampler saves, every two seconds, so a push
   would be no sooner; the picture is private, so a hub would need subscriber keys and private
   updates; a plain request keeps the session, the sign-in and the content security policy as
   they are. The page shows a change by comparing each answer with the one before.
4. **The page**, one SVG drawn by a Stimulus controller at the sheet's real width, with the theme's
   colours, reached from the logo and a Dashboard entry above Settings.

## Left as they were

History is the sampler's hour, kept in its file; nothing older is stored. Tokens are counted when
a turn ends, since no provider reports them while it runs.

## Barney opens on it (owner, 2026-11-30)

`/` is the dashboard with no project chosen: the left column leaves the project, its jobs and the
week's use out, their place empty. Clicking a project on the map chooses it and stays on the
dashboard, the project outlined in the accent; `/dashboard` keeps the project chosen. A new job
moved to `/jobs/new`, and with no project chosen it and a job's page go to `/`.
