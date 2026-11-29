# Settings sections open on what they hold, never on a form

Decided by the owner, 2026-11-29: clicking a Settings section (Hosts, AI providers, Projects,
Instructions, People) no longer opens its add form. A section with a list opens on an empty
state in the main pane (`Settings:Empty`): "Choose a host" while the list has items, "No hosts
yet" with a button that adds the first one while it has none. People, which has no list, opens on
its table with a button to invite someone.

Adding is its own page, reached by the list's + (or that button): `/settings/new/<section>`. The
addresses sit under `/settings/new/` rather than `/settings/<section>/new` so they can never be
taken for an item: a host, provider or project whose key is `new` stays reachable.

Amends `2026-11-27-setup-wizards.md` ("the wizard or form in the main panel"): the form is there
once asked for. Pinned by `tests/Settings/SettingsWizardsTest::testEverySectionOpens`.
