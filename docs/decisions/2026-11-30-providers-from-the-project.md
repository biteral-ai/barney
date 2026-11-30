# A project chooses its provider; Barney checks a key itself

Decided by the owner, 2026-11-30. Amends `2026-11-29-provider-wizard.md`: its Projects and Check
steps are gone.

## Why

Choosing, while adding a provider, which projects will use it was confusing, and the first
provider is usually added before any project exists ("No project has an environment yet"). The
check needed a project's container to ask the provider a question in, which is why it came after
the projects.

## What changed

1. **Adding a provider** is the kind, then its name and key. Barney pins the version it was tested
   with and lands on the provider's page, which follows the check of the key.
2. **The check** is made by Barney itself, from the quick worker: one request to the provider's
   models listing (Anthropic's `GET /v1/models`, Google's `GET /v1beta/models`), which spends no
   tokens and needs no work host and no project. It runs when a provider is added, when its
   credential changes, on "Check again", and once a day for every provider. A listing keeps the
   account's models; a refusal shows on the provider's page and in the left column, as a turn's
   refusal does; a provider that cannot be reached keeps the models it listed last. This is the one
   call the app makes to an AI provider, and no AI runs in it.
3. **A project chooses its provider**, among those configured, when it is added (the only one is
   chosen already; none can be added without one), and switches to another on its page once built
   (the container rebuilt, the clone and setup kept).
4. **The models come from the account**, not from a list in Barney: the message box shows the
   current ones (the newest of each family), and "More models" opens every other model the account
   offers. Before any listing, the program's own list stands in. A turn runs only on a model the
   provider offers.
5. **What the listing says about each model is kept**: its context window and whether it reads
   images (shown on the provider's page), and, for Claude, the effort levels it accepts: the box
   offers only those, and a level the model refuses is never passed to the program.

## Open

- Whether a Claude subscription token (`claude setup-token`) may read the models listing was not
  verified when this was built. If a good token is answered 403, subscriptions need another check.
- The context window and image support are shown, not used yet: nothing in a conversation measures
  its context, and messages take no images.

Verified on sarge the same day: a subscription token reads the models listing (14 models).
