# Confirming who you are with the authenticator's code alone, in a popup

Decided by the owner, 2026-11-30. Amends how `2026-11-29-hardening.md`'s "Confirmed" is met (removing a project asked
it too until 2026-12-01; see `2026-11-30-removing-and-credentials.md`).

## Why

The check exists so that a stolen session alone (a session cookie, an unlocked laptop) cannot hand
Barney over or lose data. What such a session lacks is the person's phone: the code their
authenticator shows now is enough to stop it. Asking the password as well only adds protection
against someone holding both the unlocked laptop and the phone, and it made every such form two
fields longer.

## What changed

- `ConfirmIdentityCommand` checks the authenticator's code alone. On an installation that asks for
  no code (`SecondStep`, development only) it checks the password instead.
- `Access:Confirm` is a popup: sending the form opens it, it asks for the code (or the password),
  and its Confirm sends the form with the button that sent it. The forms keep only their own
  fields.
- The tries stay limited as before (`ConfirmationThrottle`: five per 15 minutes), so a six-digit
  code cannot be guessed through it.
