---
name: feedback-settings-open-empty
description: Settings sections (and any list + detail screen) open on an empty state, never on an add form
metadata:
  type: feedback
---

A screen with a list and a main pane opens with the main pane on an empty state ("Choose a ...",
or "No ... yet" with an add button while the list is empty). The add form is reached only from the
list's + (or that button), on its own address. Never open the add form by default.

**Why:** the owner, 2026-11-29: "when clicking providers in the settings, the right panel should be
empty (empty state, do not open the add provider panel by default), same for other features".

**How to apply:** every new list screen (Settings section or other) uses `Settings:Empty` or
`EmptyState` in its main pane when nothing is chosen; drafts show that opening state first.
Decision: `docs/decisions/2026-11-29-settings-open-empty.md`.
