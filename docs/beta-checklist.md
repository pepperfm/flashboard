# Beta release checklist

## Flashboard 0.6.2 · 2026-12-31

The [0.6.2 tag](https://github.com/pepperfm/flashboard/tree/0.6.2) and [Packagist release](https://packagist.org/packages/pepperfm/flashboard#0.6.2) resolve to [caddd20](https://github.com/pepperfm/flashboard/commit/caddd2053b386e82a39d2dbc34aec4abe7d06783).

- [x] Review the [public contracts](contracts.md), [host access](installation.md#access), Resource routes and [workspace guide](workspaces.md). The screen schema stays at `2026-03-v1`.
- [x] Update the package changelog, upgrade guide and documentation site for 0.6.x.
- [x] PHP 8.5.13 and 8.6.1 each passed 348 tests and 2,111 assertions with SQLite and disposable PostgreSQL 17. PHPStan, Pun, Composer audit and Bun audit passed.
- [x] All 30 Bun tests and six Chromium scenarios passed. TypeScript covered Vue, Bun tests and Playwright. A clean Vite rebuild reproduced the full distribution byte for byte.
- [x] Check create/edit validation and retry, generated read-only navigation, a zero-valued select and independent filter reset, Russian feedback, touch actions at 390 px, dashboard metrics and rich text loading.
- [x] Exercise two temporary Laravel 13.44.1 hosts with synthetic data. Compare asset publication over 0.6.1 and into an empty target. Verify doctor, guest redirect, login, action submission, relation chips, timeline pagination, JSON display and return to the host frontend. A missing explicit policy for the sample Task Audit resource remains a host warning.
- [x] Run documentation lint, typecheck and production build. Compare the seven changed local raw Markdown responses with the local documentation MCP tool.
- [x] [Branch CI](https://github.com/pepperfm/flashboard/actions/runs/52843605089) and [tag CI](https://github.com/pepperfm/flashboard/actions/runs/52844080133) passed on the same commit.
- [x] On Laravel 13.50.0, verify both a clean install from Packagist and an in-place Composer upgrade from 0.6.1 to 0.6.2. The existing provider stayed intact. The old manifest remained until asset publication. After publication all 51 files matched the tested archive, routes resolved and `flashboard:doctor` passed.
- [x] Verify the [published changelog](https://flashboard.pepperfm.com/release/changelog) and [upgrade guide](https://flashboard.pepperfm.com/reference/upgrading) after the documentation deployment. All 14 sitemap URLs returned HTML with matching canonical URLs. Chromium navigation and reload passed. The public MCP tool `get-raw-markdown` matched all seven updated raw pages. The `get-page`, `get-section` and `search-pages` checks passed.

## Remaining acceptance

- [ ] Verify the upgrade in the target application.
- [ ] Complete production acceptance for themes, mobile, SSR, action retries and concurrent requests. Review the broader version matrix before claiming stable support. MySQL and MariaDB are unverified.

## Beta feedback template

Include the package and host versions, database driver, browser, viewport, locale, expected and actual behavior, minimal Resource definition and reproduction steps. Remove credentials, tokens and identifying records.

## Previous verification (2026-11-26)

- [x] Screen and data-source responsibility extraction, public constructor contracts retained.
- [x] Local full PHP suite with SQLite and disposable PostgreSQL: 339 tests / 1804 assertions, zero skipped or failed; 14 existing deprecations and 4 notices.
- [x] PHPStan, Composer audit, asset manifest and source diff checks. Frontend 27 tests / 121 expectations, TypeScript, deterministic rebuild; docs site lint and typecheck.
- [x] Regression budgets for representative list, relation and metrics fixtures; authorization and scoped metadata isolation tests.
- [x] Independent Laravel 13.44.1 server-side smoke: install archive of tag 0.4.0; upgrade to current local candidate; fresh candidate install with separate Inertia root view. Composer mirrored copies, published manifest matched, referenced assets exist; provider registration, login root and guest redirect verified. PHP 8.5.13, Inertia Laravel 3.8.0, MCP 1.3.0.
