# Context map

Start here before working in an area: read its note first, update it in the same change.

| Area | Note | Status |
|---|---|---|
| Shared kernel | `app/src/Shared/CLAUDE.md` | Built |
| Projects | `app/src/Projects/CLAUDE.md` | Built: add, list, choose the current project |
| Access | `app/src/Access/CLAUDE.md` | Built: invite, set up, sign in with a second factor, sign out |
| Hosts | `app/src/Hosts/CLAUDE.md` | Built: add, trust, check a work host; Docker over SSH |
| Environments | `app/src/Environments/CLAUDE.md` | Built: a project's container, clone, setup, start; what its containers use, read all the time |
| Providers | `app/src/Providers/CLAUDE.md` | Built: Claude Code and Gemini (opencode) pinned and checked, credential, limits |
| Instructions | `app/src/Instructions/CLAUDE.md` | Built: guides, rules, skills, global and per project |
| Conversations | `app/src/Conversations/CLAUDE.md` | Built: a job's messages and Barney's answers |
| Runs | `app/src/Runs/CLAUDE.md` | Built: turns in the worker, followed live, the ledger; naming jobs on the quick worker |
| Jobs | `app/src/Jobs/CLAUDE.md` | Built: open, start by writing, titles, folders, archive, delete; the job list |
| Storage | `app/src/Storage/CLAUDE.md` | Built: the installation's bucket, its folders, pictures served |
| Backups | `app/src/Backups/CLAUDE.md` | Built: backups on a schedule into the bucket, keeping the last N or all; restoring |
| Dashboard | `app/src/Dashboard/CLAUDE.md` | Built: the installation live as one map, from the other contexts' queries |
| Terminals | `app/src/Terminals/CLAUDE.md` | Built: the terminal logs panel, each environment's step output |
| Interface components | `app/templates/components/README.md` | Page, Sidebar, Brand, Door, EmptyState, Facts, Field, Field:Area, Field:Check, Field:Choice, Field:Code, Field:Options, Field:Segments, Form:Section, Form:Row, Form:Actions, Button, IconButton, Avatar, PictureField, Notice, Status, Badge, CodeList, QrCode, Steps, CopyBlock, Terminals:Panel, Terminals:Show, Jobs:List, Jobs:Row, Jobs:Title, Jobs:Track, Dialogs, Settings:ListItem, Access:Me, Projects:Header, Projects:LogoField, Conversations:Thread, Providers:Usage, Providers:Choice, Providers:Credential, Settings:Empty, Settings:RemoveButton, Tabs, Runs:JobCost, Runs:Effort, Runs:Model, Form:Action, Need, Problem, PaneEdge, Working, Meter, Access:Confirm, Dashboard:FirstSteps, Dashboard:Welcome, Hosts:ImageField, Projects:Choose, Providers:List, Providers:Models, Environments:Commands, Environments:Files, Environments:Problems, Environments:Services |

## Context notes

The `CLAUDE.md` of each context, by its folder in the sources (checked by the tincat-dev plugin's
domain-notes check): `Shared`, `Projects`, `Jobs`, `Access`, `Hosts`, `Environments`, `Providers`, `Instructions`, `Runs`, `Conversations`, `Storage`, `Backups`, `Dashboard`, `Terminals`.

Planned contexts (`docs/architecture.md`, "Bounded contexts"): GitHub. The Settings
screens live in each context's Presentation layer (`docs/decisions/2026-11-27-setup-wizards.md`). Each gets its row here when its first code lands.
