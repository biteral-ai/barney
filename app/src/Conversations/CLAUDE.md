# Conversations

An item's conversation: what people write on it and what Lenny's agent answers. Writing on an
item is how work on it starts: the item passes to Lenny, a turn runs (Runs), and its answer comes
back here with the item waiting for its owner again.

## The model

- **`Domain/Message/Message`**: project, item, author (`Author`: a person, or Lenny), the
  author's name, the text (Markdown for Lenny's), the turn that produced it (Lenny's), whether it
  says a turn failed, when. Never changes once written.
- One turn at a time per item: `PostMessageHandler` refuses (`AgentBusy`) while the item's last
  turn is queued or running.

## Where things are

- **`Application/Command/PostMessageCommand`**: checks the item is the project's (Items'
  `ShowItemQuery`, NotFound otherwise), keeps the message, passes the item to Lenny, then queues
  the turn (Runs' `StartTurnCommand`). In that order: the turn may end before the handler returns
  (always in tests, where work runs at once). If the turn cannot be queued (no environment, no
  provider) the reason is written in the conversation and the item goes back to the person.
- **`Application/Event/TurnEndedHandler`**: Runs' `TurnEnded` adds Lenny's message (the answer,
  or why the turn failed) and passes the item back to its owner.
- **`ThreadQuery`**: the item's messages, within its project only.
- **Presentation**: `POST /items/{id}/messages` (`PostMessageController`, CSRF id
  `conversations.post`; the author's name comes from Access' `FindPersonQuery`), and the
  `Conversations:Thread` component on the item's page: the messages (Lenny's with the turn's
  tokens and seconds), the agent's last actions while it works (the part refreshes itself until
  the answer comes), the box to write in (waiting while the agent works).
- Lenny's text goes through `|markdown` (shared kernel): HTML in it is escaped, never rendered,
  and only web and mail links are kept, so neither an agent nor a page it read can put script or
  forms on Lenny's pages.
- Table `conversations_message`.

## Tests

`tests/Conversations/ConversationTest` (message, turn, reply and the item back; the next turn
resumes the session; another project's item refused; one turn at a time; a turn that cannot start
says why).
