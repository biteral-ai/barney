# Shared kernel

What every context may use. Kept small on purpose: something belongs here only when several
contexts need the very same concept.

- **`Domain/Identifier/Uuid`**: base of every typed id; generates UUID v7 itself (no framework).
  **`ProjectId`** lives here because every context scopes by project
  (`docs/decisions/2026-11-27-one-project-at-a-time.md`).
- **`Domain/Time/Clock`**: the only source of "now" (UTC). Bound to `Infrastructure/Time/SystemClock`.
- **`Domain/Exception/DomainException`**: base of every broken business rule. **`NotFound`** covers
  both "does not exist" and "belongs to another project", deliberately indistinguishable.
- **`Application/Bus`**: the `CommandBus`, `QueryBus` and `EventBus` ports, the `Command`, `Query`
  and `DomainEvent` markers, and the `#[AsCommandHandler]`, `#[AsQueryHandler]`,
  `#[AsEventHandler]` attributes. `QueryBus::ask($query, View::class)` checks the answer's class.
- **`Infrastructure/Bus`**: the Messenger adapters; they unwrap `HandlerFailedException`, so a
  caller catches the domain exception itself.
- **`Infrastructure/Doctrine/UuidType`**: base of every id column type (36-character text).
- **`Presentation/Http/HealthController`**: `GET /health`, 200 only when the database answers.
- **`Presentation/Http/AppearanceController`**: `GET /settings/appearance`, the themes and light or
  dark. It stores nothing: the choice lives in the browser for now. Its `THEMES` list, the inline
  script of `base.html.twig` and `assets/styles/themes.css` must name the same themes.
- **`Presentation/Twig/WaitedExtension`**: the `waited` filter ("38 min", "2 h", "3 d").
