# Conversations

A job's conversation: what people write on it and what Barney's agent answers. Writing is how a
job starts and how work on it goes on: the job passes to Barney, a turn runs (Runs), and its answer comes
back here with the job waiting for its owner again.

## The model

- **`Domain/Message/Message`**: project, job, author (`Author`: a person, or Barney), the
  author's name, the text (Markdown for Barney's), the turn that produced it (Barney's), whether it
  says a turn failed, when. Never changes once written.
- One turn at a time per job: `PostMessageHandler` refuses (`AgentBusy`) while the job's last
  turn is queued or running.

## Where things are

- **`Application/Command/PostMessageCommand`**: checks the job is the project's (Jobs'
  `ShowJobQuery`, NotFound otherwise), keeps the message, passes the job to Barney, then queues
  the turn (Runs' `StartTurnCommand`) at the effort and on the model chosen in the box (`effort`, `model`, or null). In that order: the turn may end before the handler returns
  (always in tests, where work runs at once). If the turn cannot be queued (no environment, no
  provider) the reason is written in the conversation and the job goes back to the person.
- **`Application/Command/StartConversationCommand`**: a person starts a job by writing. Starts it
  (Jobs' `StartJobCommand`, no title yet), queues its naming (Runs' `NameJobCommand`, on the quick
  worker), or, when that cannot even be queued, has the first words stand in (Jobs'
  `SuggestTitleCommand`); then posts the message as above. Answers the job's id.
- **`Application/Command/DiscardJobCommand`**: deletes a job for good: its messages, its turns
  (Runs' `ForgetJobTurnsCommand`), then the job (Jobs' `DeleteJobCommand`), in one transaction;
  refused (`AgentBusy`) while any of its turns, the naming included, is open.
- **`Application/Event/TitleSuggestedHandler`**: Runs' `TitleSuggested` (a title, or none when the
  naming failed) goes to Jobs' `SuggestTitleCommand`; a job deleted meanwhile is let go.
- **`Application/Event/TurnEndedHandler`**: Runs' `TurnEnded` adds Barney's message (the answer,
  or why the turn failed) and passes the job back to its owner.
- **`ThreadQuery`**: the job's messages, within its project only.
- **Asking about a step that stopped** (`Presentation/Http/AskAboutStepController`, `POST
  /jobs/about-step/{project}`, the button of a project's page when Barney found no cause it knows:
  `docs/decisions/2026-12-01-saying-why.md`): opens a job in that project whose first message says
  which step stopped and the end of what it printed (Environments' `ShowEnvironmentQuery`), and
  starts the agent's turn. Only on the person's asking. Pinned by `AskingAboutAStepTest`.
- **Presentation**: `POST /jobs` (`StartConversationController`, from the new job's page) and
  `POST /jobs/{id}/messages` (`PostMessageController`), both with CSRF id `conversations.post`
  (the author's name comes from Access' `FindPersonQuery`); `POST /jobs/{id}/delete`
  (`DiscardJobController`, with Jobs' `JobForms::CSRF_ID`, posted from the confirmation dialog);
  and the `Conversations:Thread` component on the job's page: the messages (Barney's with the turn's
  tokens and seconds), the agent's last actions while it works (the part refreshes itself until
  the answer comes), the box to write in (waiting while the agent works).
- Barney's text goes through `|markdown` (shared kernel): HTML in it is escaped, never rendered,
  and only web and mail links are kept, so neither an agent nor a page it read can put script or
  forms on Barney's pages.
- Table `conversations_message`.

## Tests

`tests/Conversations/ConversationTest` (message, turn, reply and the job back; the next turn
resumes the session; another project's job refused; one turn at a time; a turn that cannot start
says why; a job started by writing is named by the lightest model with no tools and its own
session left alone, the naming's tokens counted; a job that cannot be named takes its first words;
deleting a job takes its conversation and turns, and is refused while Barney works on it).
- **A project removed** (Projects' `ProjectRemoved`, `Application/Event/ProjectRemovedHandler`)
  takes its messages with it. Pinned by `tests/Settings/RemovingTest`.
