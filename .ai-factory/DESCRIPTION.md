# Project: Flashboard

## Overview
Flashboard is a PHP 8.5+ package for Laravel 13 applications that provides a backend-driven admin runtime for internal panels.
The package is intended to turn declarative resource definitions into a ready-to-use `/admin` experience with consistent UX, predictable contracts, and strong escape hatches for custom workflows.

## Current Project State
- The 0.6.x beta includes a typed Resource DSL, session authentication, Eloquent lists, CRUD forms, detail formatting, scoped relations, actions, metrics and custom pages.
- Inertia 3, Vue 3 and Nuxt UI 4 render the bundled panel. English and Russian are supported. The host owns policies, data scopes, labels and business logic.
- The opt-in local MCP harness inspects models and resources and offers guarded Resource generation. The documentation site is maintained separately.
- Package tests cover SQLite and PostgreSQL. Playwright runs the compiled UI against an isolated Laravel host. See `docs/beta-checklist.md` for remaining acceptance work.

## Core Features
- Declarative resource API with dedicated `table()`, `form()`, `detail()` or `infolist()`, `actions()`, and `pages()` surfaces
- Typed resource config nodes for columns, fields, sections, tabs, filters, scopes, and detail entries, with legacy array definitions still supported as a compatibility bridge
- Admin runtime covering auth shell, layout, navigation, tables, forms, detail pages, actions, notifications, and permissions
- Backend-driven payload contracts so the UI layer can render resources consistently
- Escape hatches for custom queries, save pipelines, actions, page components, relation screens, toolbars, and policies
- Support for both classic CRUD resources and custom operator workspaces such as queues, review screens, and processing flows

## Tech Stack
- **Language:** PHP 8.5+
- **Framework:** Laravel package targeting Laravel 13 host applications
- **Database:** Host application database; the package should avoid owning a mandatory database schema by default
- **ORM:** Eloquent in the consuming Laravel application
- **Frontend/UI:** Backend-driven admin UI runtime rendered through Inertia + Vue with Nuxt UI, VueUse interaction helpers, and a Vite asset pipeline
- **Integrations:** Panel auth, permissions, routing, notifications and an opt-in local MCP server for resource authoring
- **Dev Tooling:** PHPUnit, PHPStan, Pun, Bun, vue-tsc, Vite and Playwright with a disposable Laravel host

## Product Goals
- Ship a package that can be installed and expose a working `/admin` panel quickly
- Standardize repeated admin patterns instead of forcing every project to rebuild them
- Keep the public API predictable and declarative for common cases
- Preserve extensibility for complex business workflows and non-CRUD operator screens
- Decouple domain-specific business logic from the package runtime

## Architecture Notes
- This repository is a reusable library, not an end-user application
- The main product layers are `Admin Core`, `Admin UI`, and `Host Application Layer`
- The public API should favor dedicated declarative surfaces over a single overloaded field DSL
- Package internals should be backend-driven and contract-first
- The architecture should optimize for a stable 80/20 model: common admin work declarative, complex workflows customizable

## Non-Functional Requirements
- Logging should defer to the host Laravel application's configuration
- Public contracts should remain stable and versionable as the package matures
- Navigation, actions, and visibility rules must be permission-aware
- UX should stay consistent across tables, forms, detail screens, and workflow pages
- Package internals should avoid project-specific business logic and stay framework-aligned

## Architecture
See `.ai-factory/ARCHITECTURE.md` for detailed architecture guidelines.
Pattern: Modular Monolith with layered internals.
