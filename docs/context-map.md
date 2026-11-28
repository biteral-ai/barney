# Context map

Start here before working in an area: read its note first, update it in the same change.

| Area | Note | Status |
|---|---|---|
| Shared kernel | `app/src/Shared/CLAUDE.md` | Built |
| Projects | `app/src/Projects/CLAUDE.md` | Built: add, list, choose the current project |
| Access | `app/src/Access/CLAUDE.md` | Built: invite, set up, sign in with a second factor, sign out |
| Hosts | `app/src/Hosts/CLAUDE.md` | Built: add, trust, check a work host; Docker over SSH |
| Environments | `app/src/Environments/CLAUDE.md` | Built: a project's container, clone, setup, start |
| Providers | `app/src/Providers/CLAUDE.md` | Built: Claude Code pinned and checked, credential, limits |
| Instructions | `app/src/Instructions/CLAUDE.md` | Built: guides, rules, skills, global and per project |
| Conversations | `app/src/Conversations/CLAUDE.md` | Built: a job's messages and Barney's answers |
| Runs | `app/src/Runs/CLAUDE.md` | Built: turns in the worker, followed live, the ledger; naming jobs on the quick worker |
| Jobs | `app/src/Jobs/CLAUDE.md` | Built: open, start by writing, titles, folders, archive, delete; the job list |
| Interface components | `app/templates/components/README.md` | Page, Sidebar, Brand, Door, EmptyState, Facts, Field, Field:Area, Field:Choice, Button, IconButton, Notice, CodeList, QrCode, Steps, CopyBlock, Log, Jobs:List, Jobs:Row, Jobs:Title, Jobs:Track, Dialogs, Settings:ListItem, Access:Me, Projects:Header, Projects:Manager, Conversations:Thread, Providers:WeeklyLimit, Runs:JobCost |

## Context notes

The `CLAUDE.md` of each context, by its folder in the sources (checked by the tincat-dev plugin's
domain-notes check): `Shared`, `Projects`, `Jobs`, `Access`, `Hosts`, `Environments`, `Providers`, `Instructions`, `Runs`, `Conversations`.

Planned contexts (`docs/architecture.md`, "Bounded contexts"): GitHub. The Settings
screens live in each context's Presentation layer (`docs/decisions/2026-11-27-setup-wizards.md`). Each gets its row here when its first code lands.
