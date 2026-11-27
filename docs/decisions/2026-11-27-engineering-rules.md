# Engineering rules: those of the photographic fund project

Decided by the owner, 2026-11-27: Lenny follows the engineering, documentation, testing and
interface rules of the Llorenç Herrera photographic fund web services, listed in `CLAUDE.md`.

Three differences, approved with them:

1. **One application, not two.** The fund splits a JSON API from a web front. Lenny is one
   container, so a context's Presentation layer holds its web controllers directly. The layering is
   otherwise identical.
2. **SQLite, not PostgreSQL** (decision 2026-11-27-stack).
3. **A `CLAUDE.md` per context, not a `CONTEXT.md`.** The owner's tincat-dev plugin names domain
   notes `CLAUDE.md` and checks them; Claude Code also loads that name automatically when working
   in the folder.
