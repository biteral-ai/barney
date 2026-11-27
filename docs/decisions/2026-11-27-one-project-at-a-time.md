# One project at a time

Decided by the owner, 2026-11-27: the project is chosen as a global setting, and the interface
never shows data from several projects at once.

Consequences: `ProjectId` is in the shared kernel; every context's data carries it; every
repository read takes it; every page scopes to the Projects context's `CurrentProject`; another
project's item answers 404. Token counts and costs are per project too. The weekly limits of a
provider are the one thing shown across projects, since they are the account's, not a project's.
