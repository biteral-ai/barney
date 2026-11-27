# Interface components

The interface is built only from these (CLAUDE.md, rules 15 and 16). Template-only components live
here; a component that needs data has a PHP class in its context's `Presentation/Twig` and its
template under a folder named after the context. A component's own styles, when Tabler lacks
something, are in `assets/styles/components/<name>.css`; its behaviour in
`assets/controllers/<name>_controller.js`.

| Component | Purpose | Props | When to use, when not |
|---|---|---|---|
| `Window` | The desktop-like frame of a screen; remembers which panels are minimized (`window_controller.js`, `window.css`) | none | Every screen inside the app. Not for pages outside it (the no-project page) |
| `Window:Panel` | One column of the window; `.whenOpen` content hides and `.whenMinimized` content shows while minimized | `name` (rail, list, main, facts), `surface` | Each of a screen's columns |
| `Window:Toggle` | The button that minimizes or restores a panel | `panel`, `icon`, `label` | At the top of a minimizable panel |
| `Rail` | The navigation panel: brand, project selector, sections, colour switch, minimize | `active`, `needsYou` | First child of every `Window` |
| `Brand` | Lenny's mark and name | none | The rail; pages outside the window |
| `Nav:Link` | One section in the navigation, with a count of what needs the person there | `route`, `icon`, `label`, `active`, `count` | Only inside `Rail` |
| `ThemeSwitch` | Cycles the colours: system, light, dark (`theme_controller.js`) | none | Only inside `Rail` |
| `EmptyState` | What a panel shows when it has nothing, and what to do about it (Tabler `empty`) | `icon`, `title`, `text` | Any empty list or panel. Not for errors |
| `Item:Group` | A titled group of the Inbox with its count; renders nothing when empty | `title`, `items`, `current` | The Inbox list |
| `Item:Row` | One item in a list: title, chip of what it asks, source, how long it waited | `item`, `current` | Inside `Item:Group` |
| `Item:Track` | The steps of an item's life, amber when it waits for the owner (`item-track.css`) | `item`, `track` | An open item's header |
| `Projects:ProjectSwitcher` | The project selector; posts at once (`autosubmit_controller.js`) | none | Only inside `Rail` |
