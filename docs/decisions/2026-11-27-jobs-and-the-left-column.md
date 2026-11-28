# Jobs, and the left column that lists them

Decided 2026-11-27 by the owner, replacing the Inbox: "there should be no inbox concept, each job
is listed in the left column, jobs for the selected project". It refines
`2026-11-27-redesign-and-themes.md` (and the window of `2026-11-27-interface.md`): nothing folds
or hides any more, and the details pane shows only where it carries facts.

- **"Item" becomes "job"** everywhere, code included (the Jobs context, `jobs_job`, `job_id`), so
  the code speaks the interface's word. The existing rows were renamed, not recreated.
- **A job is started by writing to Lenny** (`/`, "New job"). Its title is suggested from that
  first message by a small separate call to the provider's lightest model (Claude Code's
  `haiku`), with no tools, no session and a one-line system prompt instead of the program's own;
  measured on sarge: about 2,900 tokens, five to nine seconds, counted in the job's cost as
  "Naming the job". An animated placeholder stands in meanwhile. The call runs on a second worker
  (`worker-quick`, transport `quick`) so it never waits behind a turn. When naming fails or cannot
  run, the message's first six words stand in. The person can rename a job at any time; a title
  they gave is never replaced.
- **The left column**: the project at the top with a button opening the projects manager (every
  project, open one, its settings, add one) and "..." for the project's own settings (its
  environment, its instructions); a "New job" button; the jobs, the latest activity first, in
  folders the person creates (rename, remove: the jobs stay) and outside any; "Archived" at the
  end, always there while it holds a job. A job is one line, as in the Claude app: its title, a
  status dot, and "...", shown over its end on hover, which renames it, moves it to a folder,
  archives it or brings it back, and deletes it. Deleting is for good, with its conversation and
  turns, after a confirmation, and is refused while Lenny works on it. The settings shared by every
  project sit at the bottom of the column.
- **Ordering** by latest activity, and the rename to "job" in the code, were the owner's open
  choices: taken as recommended when the owner answered only the title question.
