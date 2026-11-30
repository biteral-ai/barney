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
- **`Infrastructure/Bus`**: the Messenger adapters; the command and event buses unwrap
  `HandlerFailedException`, so a caller catches the domain exception itself, a subscriber's
  refusal included (an event published inside a command runs in its transaction: one subscriber
  throwing undoes the command).
- **`Infrastructure/Doctrine/UuidType`**: base of every id column type (36-character text).
- **`Presentation/Http/HealthController`**: `GET /health`, 200 only when the database answers.
- **`Presentation/Http/AppearanceController`**: `GET /settings/appearance`, the themes, light or
  dark, and the conversations' typeface. It stores nothing: the choices live in the browser for now.
  Its `THEMES` list, the inline script of `base.html.twig` and `assets/styles/themes.css` must name
  the same themes; its `CHAT_FONTS`, the same script and `assets/styles/chat-fonts.css` the same
  fonts.
- **`Presentation/Twig/WaitedExtension`**: the `waited` filter ("38 min", "2 h", "3 d"), and
  `ago` for a sentence that says when something happened ("38 min ago", "just now"; never write
  "{when} ago" around `waited`, which gives "just now ago").
- **`Presentation/Twig/MarkdownExtension`** (`|markdown`, for what an agent wrote): HTML escaped,
  links only to web and mail addresses, opened without a referrer, and an image shown as a link to
  it, never fetched (`SafeLinkRenderer`): a reply cannot make the browser send what the agent read.
- **`Presentation/Http/ContentSecurityPolicy`** and **`SecurityHeadersListener`**: every answer
  loads scripts, styles, fonts and images from Barney only, cannot be framed, is never
  content-sniffed and sends no full address elsewhere. Inline scripts carry the request's nonce
  (`csp_nonce()`: the theme script and the import map in `base.html.twig`). The stylesheets are
  links in `base.html.twig`, not imports in `app.js`: imported, each would be a `data:` module the
  policy refuses. A served file keeps its own stricter policy.
- **`Presentation/Http/StrangerErrorListener`**: with debug on (development), a failure's trace is
  shown only to someone signed in; anyone else gets its status line.
- **`Infrastructure/Logging/RedactSecretsProcessor`**: no log record carries a token, password,
  passphrase, credential or code, nor a setup link's token in an address. Doctrine's channel (each
  query's parameters) is never written (`monolog.yaml`); the development log rotates daily, a week
  kept.
- **`Application/Port/Images`** (`Infrastructure/Images/GdImages`): takes PNG, JPEG or WebP (5 MB,
  8000 pixels at most) and draws it again as a centred square WebP; anything else is refused.
- **`Application/Port/MaintenanceMode`** (`Infrastructure/Maintenance/MaintenanceFlag`, the
  `var/maintenance` file) and **`Presentation/Http/MaintenanceListener`**: while it is on, every
  request answers 503 with `maintenance.html.twig` (a restore in progress).
