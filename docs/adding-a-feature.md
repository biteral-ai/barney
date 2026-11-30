# Adding a feature: the loop

Every feature takes the same shape, so that reviews look at the domain rather than the plumbing.
Read the context's `CLAUDE.md` (via `docs/context-map.md`) first. Reference slice: Jobs (the job
list).

1. **Domain** (`src/<Context>/Domain`): aggregate, value objects, enums, domain exceptions,
   repository interface. Plain PHP. The invariants live here (`Job::moveTo` refuses a phase the
   job's life does not allow).
2. **Application** (`src/<Context>/Application`): commands and handlers (`#[AsCommandHandler]`,
   return nothing or an id); queries and handlers (`#[AsQueryHandler]`) answering with read models
   (`*View`); ports the context offers or needs (`Application/Port`). Another context is used only
   through its Application namespace; add the dependency to `deptrac.contexts.yaml` with the reason.
3. **Infrastructure** (`src/<Context>/Infrastructure`): Doctrine repository, XML mapping in
   `Infrastructure/Persistence/Mapping/<Folder>.<Class>.orm.xml`, an id column type registered in
   `config/packages/doctrine.yaml`, the port bindings in `config/services.yaml`. Every read takes the
   project. Then `doctrine:migrations:diff`, tidy the migration, migrate.
4. **Presentation** (`src/<Context>/Presentation`): thin controllers and console commands that
   dispatch on the buses; Twig components with a class when a component needs data.
5. **Templates** compose components only; a new visual need is a new or extended component
   (documented in `templates/components/README.md`), never page CSS. Every word through
   `translations/`.
6. **Security and reliability**: check what the feature adds against each principle of the
   plugin's standing rules, using the mechanism Barney's `CLAUDE.md` names for it: each new form
   carries its token, each sensitive one `<twig:Access:Confirm />`; each read and write takes the
   project; nothing slow runs in the request; nothing started stays open on a failure; no inline
   script or handler; every value reaching a shell is checked.
7. **Tests** only where the policy says (CLAUDE.md, rule 14), each stating what it protects.
8. **`task ci`**: style, static analysis, both deptrac configs, schema validation, Twig, container
   and YAML lint, tests. Fix the cause, never add an ignore.
9. **Docs in the same change**: the context's `CLAUDE.md`, `docs/context-map.md`,
   `docs/architecture.md` if the architecture moved, a decision file for any choice the owner
   should find later.
