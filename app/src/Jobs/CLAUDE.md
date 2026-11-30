# Jobs

Work jobs: a defect, a request or a question, from the moment it is written until it ships or is
parked, and how the person keeps them: titles, folders, the archive. The current project's jobs
are the left column of every screen (`Jobs:List`); a job opens on the right.

## The model

A job's state is two things, both enums in `Domain/Job`:

- **`Phase`**, where it is in its life: discussion, proposal, building, review, ready-to-commit,
  shipped, parked. The track at the top of a job shows it. `Phase::canMoveTo` is the whole
  table of allowed moves: forward one step at a time, plus proposal back to discussion, review
  back to building, any open phase to parked, parked back to discussion. Shipped is final.
- **`Turn`**, who it waits for: owner, barney, outside, nobody. A row of the list shows it as a
  dot (amber when it waits for the person). A closed job (shipped, parked) waits for nobody; an
  open one always waits for someone (`IllegalMove` otherwise).

Around them (`Domain/Job/Job`):

- **Title.** `Job::open` (backlog, a role) takes one. `Job::start` (the person writes to Barney)
  has none until one is suggested from the first message (`suggestTitle`, Runs' naming); once the
  person names it (`rename`), suggestions are ignored (`titleByPerson`).
- **`lastActivityAt`**: the list's order, newest first. `waitingSince` restarts on every change
  of turn.
- **`folderId`** (`Domain/Folder/Folder`: a project's folder with a name; removing it leaves its
  jobs out of any folder) and **`archivedAt`**. An archived job keeps its folder and returns to it
  when brought back.

Deleting a job is for good and takes its conversation and turns with it: Conversations'
`DiscardJobCommand` removes the messages, has Runs forget the turns, then sends
`DeleteJobCommand` here, refusing while any turn of the job is open.

## Where things are

- **`Application/Command`**: `OpenJobCommand`, `StartJobCommand` (both answer the id; the caller
  resolved the project through Projects), `PassTurnCommand` (Conversations, when a person writes
  and when Barney answers), `RenameJobCommand`, `SuggestTitleCommand` (the suggested title, or the
  first message's first six words when naming failed or could not run), `FileJobCommand` (the
  folder must be the project's), `ArchiveJobCommand`, `DeleteJobCommand`, and the folders'
  `CreateFolderCommand`, `RenameFolderCommand`, `RemoveFolderCommand`.
- **`Application/Query`**: `JobListQuery` (answers `JobListView`: folders with their jobs, jobs in
  no folder, archived jobs), `ShowJobQuery` (throws `NotFound` for another project's job).
- **`Application/JobForms`**: the CSRF id every form changing a job posts with, Conversations'
  deleting included.
- **`Infrastructure/Persistence`**: tables `jobs_job` (index on project and latest activity) and
  `jobs_folder`. Every read filters by project in the query itself.
- **`Presentation`**: `GET /jobs/new` (a new job: the person writes its first message, posted to
  Conversations' `POST /jobs`) and `GET /jobs/{id}` (`JobsController`, templates
  `templates/jobs/`; with no project chosen both go to `/`, the dashboard); the actions of `ManageJobsController`, each back to the page it came from;
  the `Jobs:List` component; `barney:jobs:open <project> <title> [--source=]`.
- **Words**: the chip of a row is `job.chip.<turn>.<phase>` in the translations, so every pair
  that can happen needs a text.

Pinned by `tests/Jobs/Domain/JobLifeTest` (the life's rules, a person's title kept),
`tests/Jobs/Application/FoldersStayInTheirProjectTest` (folders, removing one, the archive) and
`tests/Jobs/Presentation/JobListShowsOneProjectTest` (one project at a time).
- **A project removed** (Projects' `ProjectRemoved`, `Application/Event/ProjectRemovedHandler`)
  takes its jobs and folders with it. Pinned by `tests/Settings/RemovingTest`.
