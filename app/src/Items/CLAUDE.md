# Items

Work items: a defect, a request or a question, from the moment it is written until it ships or is
parked. The Inbox is this context's main screen.

## The model

An item's state is two things, both enums in `Domain/Item`:

- **`Phase`**, where it is in its life: discussion, proposal, building, review, ready-to-commit,
  shipped, parked. The track at the top of an item shows it. `Phase::canMoveTo` is the whole
  table of allowed moves: forward one step at a time, plus proposal back to discussion, review
  back to building, any open phase to parked, parked back to discussion. Shipped is final.
- **`Turn`**, who it waits for: owner, lenny, outside, nobody. The Inbox groups by it. A closed
  item (shipped, parked) waits for nobody; an open one always waits for someone (`IllegalMove`
  otherwise).

`Item::open` starts in discussion, waiting for the owner. `waitingSince` restarts on every change
of turn, which is what the Inbox's "38 min" reads. `Source` says where it came from (backlog,
sentry, papercut, conversation).

This model is the first cut, for the owner to review with the workflow: what each phase allows the
roles to do, and the stops for a decision, come with the Conversations and Runs contexts.

## Where things are

- **`Application`**: `PassTurnCommand` (the item now waits for someone else; Conversations uses it
  when a person writes and when Lenny answers), `OpenItemCommand` (answers the `ItemId`; the caller has resolved the project
  through Projects), `ListInboxQuery` (answers `InboxView`: needs you, Lenny is working, waiting,
  parked; shipped items left out; longest wait first), `ShowItemQuery` (throws `NotFound` for
  another project's item).
- **`Infrastructure/Persistence`**: table `items_item`, index on (project, phase, waiting since)
  for the Inbox. Every read filters by project in the query itself.
- **`Presentation`**: `GET /` and `GET /items/{id}` (`InboxController`, template
  `templates/items/inbox.html.twig`); `lenny:items:open <project> <title> [--source=]`.
- **Words**: the chip of a row is `item.chip.<turn>.<phase>` in the translations, so every pair
  that can happen needs a text.

Pinned by `tests/Items/Domain/ItemLifeTest` (the life's rules) and
`tests/Items/Presentation/InboxShowsOneProjectTest` (one project at a time).
