---
name: reference-browser-check
description: How to see a Barney page in headless Chromium without signing in as the owner or touching the dev database.
metadata:
  type: reference
---

A throwaway Barney on its own SQLite file, inside `barney-app`, never the owner's dev database:

1. `export DATABASE_URL=sqlite:///%kernel.project_dir%/var/data/barney_check.db`, then
   `APP_ENV=dev php bin/console doctrine:schema:create`.
2. Seed data with a PHP script booting `new App\Kernel('test', true)` and reading services from
   `test.service_container` (the dev container keeps them private), same `DATABASE_URL`.
3. `APP_ENV=dev php bin/console barney:access:invite check@example.test Check` prints `/setup/<token>`.
4. Serve with `APP_ENV=dev BARNEY_DEV_PASSWORD_ONLY=1 php -S 0.0.0.0:8499 -t public` (dev, not test:
   the test environment does not serve the asset mapper's files). Reach it at the container's IP.
5. Playwright (`/root/.venvs/pw/bin/python`): the setup page shows the authenticator secret in
   `code.fs-4`; compute the TOTP (RFC 6238, SHA-1, 30 s) and type it in the code boxes; then sign
   in with the password only.
6. Afterwards stop the server (no `pkill` in the image: kill the pid found in `/proc/*/cmdline`) and
   delete `barney_check.db`. Serving a page may download Tabler icons into `assets/icons/tabler/`:
   those belong to the change that uses them.
