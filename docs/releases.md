# Releases

## Release Track

- `0.x` — beta and pre-stable iterations
- `1.0` — first stable contract release

## Beta Release Process

1. Run package checks
2. Replace candidate and unreleased labels with the final version and date in the package and companion documentation. Check the roadmap and release checklist.
3. Validate host-app example
4. Confirm schema version expectations
5. After release approval, tag the exact commit that passed CI and verify the tag workflow.
6. Confirm the Packagist source reference, install the published version in a temporary Laravel host and compare published assets with the tag.
7. Check direct page URLs, raw Markdown and MCP in the deployed docs. Record completed checks in the [release checklist](beta-checklist.md) and leave unverified items open.

## Release Diagnostics

During release prep verify:

- provider-based panel config resolves before route/runtime boot
- `flashboard:make-provider` generates a working host provider
- inline `Flashboard::configure()` still works as a compatibility layer
- route registration still resolves
- JSON payload contains `schema_version`
- login flow and protected panel routes still behave correctly

## Reproducible verification

The tracked CI workflow runs the PHP suite against SQLite and a disposable PostgreSQL 17 database, PHPStan (including MCP), the frozen Bun lockfile, frontend tests, TypeScript checks, Vite build and Playwright against the compiled UI. Composer and Bun audits run against the package lockfiles. It checks the bundled asset manifest graph before and after the build without pushing generated artifacts.

Locally, create a disposable database whose name begins with `flashboard_test_`, then run:

```bash
FLASHBOARD_PG_TEST_DB=flashboard_test_local composer test -- --fail-on-skipped --fail-on-warning --fail-on-deprecation --fail-on-notice
composer analyse -- --memory-limit=512M --no-progress
composer check-assets
composer audit --locked
bun install --frozen-lockfile
bun audit
bun run test
bun run check:types
bun run build
composer check-assets
bunx playwright install chromium
bun run test:browser
```

Browser tests use Node 24, PHP CLI, OpenSSL and an isolated SQLite host listening on `127.0.0.1:18962`. The test server creates temporary storage and uses a synthetic authenticated operator. It needs no host credentials or sibling checkouts. Use `FLASHBOARD_BROWSER_CHANNEL=chrome bun run test:browser` with an existing local Chrome. Test guest login and host navigation separately.

PostgreSQL tests accept optional `FLASHBOARD_PG_TEST_HOST`, `FLASHBOARD_PG_TEST_PORT`, `FLASHBOARD_PG_TEST_USER`, and `FLASHBOARD_PG_TEST_PASSWORD` overrides. Defaults match a local Unix socket at /tmp, port 5432 and the current OS user. Never target a real application database. The test database must be created and removed explicitly.

Before tagging, verify the actual built asset files are included in Git and run the independent host installation, upgrade and browser checklist. CI is not a substitute for that host acceptance.
