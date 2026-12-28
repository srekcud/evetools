# #1879 Warm the prod cache at image build time

## Rules

1. The image build runs `cache:warmup --env=prod` with no error suppression: a failing warmup fails the build.
2. The warmup gets placeholder values for the only variables it needs: `DATABASE_URL`, `REDIS_URL`, `DEFAULT_URI`. They exist for that `RUN` instruction only: no `ENV`, no `ARG`, nothing in the image configuration or in `var/`.
3. The placeholder `DATABASE_URL` declares the PostgreSQL major version used in production (`serverVersion=16`), because the Doctrine metadata depends on the platform.
4. The built image contains the compiled container, the routes, the Doctrine metadata, the validation and serialization caches.
5. No connection to a database, Redis or RabbitMQ is needed at build time.
6. No `.env` value, secret or JWT key enters the image.

## Verification

`tests/infra/verify-prod-image.sh` builds the image and checks rules 1, 2, 4 and 6.

The cold start of #1868 (10 parallel reads on a fresh container, 5 times) is checked by hand: it needs a seeded database. Expected: no segfault.

## Out of scope

- FrankenPHP worker mode (#1868).
- The healthcheck: the image is warm, so nothing has to be warmed before the container reports healthy.
- A PHPUnit test: the behaviour is a property of the built image.
