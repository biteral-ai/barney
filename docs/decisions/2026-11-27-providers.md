# AI providers behind one contract

Decided by the owner, 2026-11-27: Lenny supports several AI providers, configured in its Settings.
Claude is the first and the only one built now; others (opencode, ChatGPT and so on) must be
addable later without reworking the application.

The contract a provider adapter fulfils, in the runner: start a conversation, continue it turn by
turn, stop it, report what each turn did and the tokens it used, and report the provider's usage
limits when it has any. The app stores and shows provider-neutral data (turns, actions, tokens,
limits), so a new provider is one adapter.

Known limit: the guards that keep agents away from production (deny rules, hooks) are Claude Code
features. For another provider, the protection rests on what does not depend on it: the runner's
unix user has no production credentials at all.
