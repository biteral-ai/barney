# Access

Who may come in. Every page but the health check, the sign-in page and a setup link needs a
signed-in person, and signing in always takes two steps: a password, then the code of an
authenticator app (or a one-time recovery code). Decision: `docs/decisions/2026-11-27-access.md`.

## The model

- **`Domain/Person/Person`**: id, email (unique, lowercase), name, and what they sign in with:
  a password hash, the authenticator secret (encrypted), recovery codes and the invitation (keyed
  fingerprints). `invite()` issues a setup link and takes away everything the person could sign in
  with before; `completeSetup()` sets password, authenticator and recovery codes together, once,
  before the link expires; `canSignIn()` needs all of them. `credentialsVersion()` is a counter
  that moves at every invite and every setup: a session opened with older credentials is closed on
  its next request (`SecurityPerson::isEqualTo`).
- **`Domain/Person/RecoveryCode`**: the shape of a recovery code (12 characters without
  look-alikes, shown as `XXXX-XXXX-XXXX`) and its normal form, so case, spaces and dashes do not
  matter when typed.
- Nothing in `access_person` can be signed in with by itself.

## Where things are

- **`Application`**: `InvitePersonCommand` (answers the one-time token; a new person needs a name,
  an existing one is invited again and loses their old access), `CompleteSetupCommand` (checks the
  link, the password length and that the authenticator's code matches before storing anything;
  answers the ten recovery codes), `UseRecoveryCodeCommand`, `ShowInvitationQuery`. Ports
  `PasswordHasher` and `Authenticator`; the shared kernel's `Secrets` encrypts and fingerprints.
- **`Infrastructure/Security`**: the bridge to Symfony Security and scheb/2fa-bundle.
  `SecurityPerson` (the user object; only id, email, name and credentials version go into the
  session), `PersonUserProvider` (a person who has not finished setup does not exist for signing
  in), `TotpAuthenticator` (RFC 6238, SHA-1, six digits, 30 s, one step of tolerance either way),
  `RecoveryCodeManager`, `SecondStepThrottle` (five codes per person per 15 minutes),
  `SymfonyPasswordHasher`.
- **`Presentation`**: `/sign-in` (`SignInController`, the firewall checks the post),
  `/sign-in/code` (the bundle's controller, template `access/second-step.html.twig`: the code in
  `Field:Code`'s boxes, a recovery code in a plain field behind a link; both send `_auth_code`,
  the one not in use disabled, `recovery_controller.js`),
  `/setup/{token}` (`SetupController`: the secret proposed is kept in the session between showing
  and posting; pages are not cached and send no referrer; a completed setup signs the person in,
  its passport marked `SecondStep::DONE_AT_SETUP` so the second step is not asked again, and the
  recovery codes can be saved as a text file), `/sign-out` (POST-free link with a CSRF
  token, handled by the firewall), `barney:access:invite <email> [name]`, `barney:install <email>
  <name>` (a new installation: keys in `.env.local` when missing, database, first setup link), and
  Settings, People (`PeopleController`: who may sign in; inviting, or inviting again, is its own
  page, `/settings/new/people`, behind a button; the link is shown once).
- **The profile image** (`/profile`, `ProfileController`, CSRF id `access.profile`;
  `SetProfileImageCommand`, `RemoveProfileImageCommand`): drawn again as a 256-pixel WebP square,
  stored through the Storage context in `profile-images/`; the person keeps only the file name.
  Shown by `Access:Me` and in Settings, People. Refused without a bucket.
- **Configuration**: `config/packages/security.yaml` (firewall, access rules, sign-in throttling
  by `Infrastructure/Security/SignInLimiter`: 25 tries per address and 5 per account and address per
  15 minutes, and 20 per account from any address per hour, so changing address gives no more
  guesses), `scheb_2fa.yaml` (the second step, code reuse refused for 90 s), `rate_limiter.yaml`
  (sign-in, second step, identity confirmation, setup links), `config/routes/scheb_2fa.yaml`. The
  counts and the used codes live in the cache pools under `var/state/cache` (`cache.yaml`), which a
  cache clear leaves alone, and are taken under a lock (`lock.yaml`).
- **Confirming who you are** (`ConfirmIdentityCommand`, `IdentityNotConfirmed`): the code the
  signed-in person's authenticator shows now, alone (what a stolen session lacks is the phone;
  owner, 2026-11-30, `docs/decisions/2026-11-30-confirming-with-the-code.md`); the password
  instead when `SecondStep` says the installation asks no code (development only). Five tries per
  15 minutes (`ConfirmationThrottle`). A code works once (`UsedCodes`,
  `Infrastructure/Security/CacheUsedCodes`: the one that signed the person in, which it hears from
  the security layer, or confirmed something else, is refused for as long as it would be accepted). Asked by `Access:Confirm`, a popup the form's own button
  opens (`confirm_controller.js`), in the forms that could hand Barney over or lose data: inviting
  someone (People), connecting or disconnecting a bucket (Storage), changing the backups'
  passphrase and restoring (Backups). Removing a project, a host or a provider asks only a
  confirmation (owner, 2026-12-01). Pinned by
  `tests/Access/Presentation/ConfirmingWhoYouAreTest` (mutation-checked).
- **An unknown email takes as long as a wrong password**: `PersonUserProvider` checks it against a
  fixed hash (`NOBODY`) before refusing, so timing does not tell whether an email exists.
- Table `access_person`. No other context depends on Access: the firewall keeps their pages behind
  it.

## Gotchas

- **`BARNEY_SECRETS_KEY` must be set** (32 random bytes in base64, in `app/.env.local`). Without
  it no page that touches a person works. Losing it makes every stored authenticator secret
  unreadable: everyone must be invited again.
- **Sign-in tries and used codes outlive a request** (cache pools). Tests that sign in clear them
  first (`tests/Support/FreshLimits`), or one test's tries make the next one wait.
- A person is invited again from the command line, which is also how a lost phone or a forgotten
  password is handled. People management moves to the Settings screen later.

## Tests

`tests/Access/Domain/PersonAccessTest` (the rules of the aggregate) and
`tests/Access/Presentation/SigningInTakesTwoStepsTest` (the door, end to end: what a stranger
reaches, password alone opens nothing, codes, recovery codes once, the limit on tries, a setup
link once, inviting again closes an open session). `tests/Support/People` makes signed-in people
for other tests.
