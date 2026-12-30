# Beta release checklist

## Local 0.6.2 candidate

- [x] Review the [public contracts](contracts.md), [host access](installation.md#access), Resource routes and [workspace guide](workspaces.md). The screen schema stays at `2026-03-v1`.
- [x] Update the package changelog, upgrade guide and documentation site for 0.6.x.
- [x] Verify PHP 8.5 and 8.6 against SQLite and disposable PostgreSQL 17. Check PHPStan, Pun and the Composer and Bun lockfiles.
- [x] Verify frontend tests, TypeScript, Vite and the distributed asset graph. Run Playwright against the compiled UI in an isolated Laravel host.
- [x] Check create/edit validation and retry, generated read-only navigation, a zero-valued select and independent filter reset, Russian feedback, touch actions at 390 px, dashboard metrics and rich text loading.
- [x] Exercise two temporary Laravel 13.44.1 hosts with synthetic data. Compare asset publication over 0.6.1 and into an empty target. Verify doctor, guest redirect, login, action submission, relation chips, timeline pagination, JSON display and return to the host frontend. A missing explicit policy for the sample Task Audit resource remains a host warning.
- [x] Run documentation lint, typecheck and production build. Compare the seven changed local raw Markdown responses with the local documentation MCP tool.

## Publication and remaining acceptance

- [ ] Verify the final Composer distribution in an independent host and review the release diff, including the bundled build manifest.
- [ ] After release approval, publish the tag and verify CI on the exact commit and tag.
- [ ] Confirm deployed documentation, raw Markdown and MCP responses. Verify the upgrade in the target application.
- [ ] Complete production acceptance for themes, mobile, SSR, action retries and concurrent requests. Review the broader version matrix before claiming stable support. MySQL and MariaDB are unverified.

## Beta feedback template

Include the package and host versions, database driver, browser, viewport, locale, expected and actual behavior, minimal Resource definition and reproduction steps. Remove credentials, tokens and identifying records.

## Previous verification (2026-11-26)

- [x] Screen and data-source responsibility extraction, public constructor contracts retained.
- [x] Local full PHP suite with SQLite and disposable PostgreSQL: 339 tests / 1804 assertions, zero skipped or failed; 14 existing deprecations and 4 notices.
- [x] PHPStan, Composer audit, asset manifest and source diff checks. Frontend 27 tests / 121 expectations, TypeScript, deterministic rebuild; docs site lint and typecheck.
- [x] Regression budgets for representative list, relation and metrics fixtures; authorization and scoped metadata isolation tests.
- [x] Independent Laravel 13.44.1 server-side smoke: install archive of tag 0.4.0; upgrade to current local candidate; fresh candidate install with separate Inertia root view. Composer mirrored copies, published manifest matched, referenced assets exist; provider registration, login root and guest redirect verified. PHP 8.5.13, Inertia Laravel 3.8.0, MCP 1.3.0.
