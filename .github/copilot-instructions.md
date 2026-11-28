# TokoKu project instructions

## Architecture

- This repository is a two-part marketplace application:
  - `backend/`: Laravel 13 API, Sanctum authentication, Eloquent models, migrations, and PHPUnit tests.
  - `frontend/`: React 19 single-page app built with Vite, React Router, Axios, and Tailwind CSS.
- Run commands from the relevant subdirectory; do not treat the repository root as an npm or Composer package.
- The frontend is served by Vite and proxies `/api` and `/storage` to `http://127.0.0.1:8000`. Preserve this integration unless the task explicitly changes API routing or environment configuration.

## Before changing code

- Read the relevant route, controller, model, frontend page/component, migration, and test before editing.
- Preserve existing product behavior and API response shapes unless a change explicitly requires otherwise.
- Keep backend and frontend changes synchronized when an endpoint or request/response contract changes.
- Do not add Laravel Boost or new dependencies during routine work. Use dependencies already present unless the task requires a package change.
- Do not edit files in `vendor/`, `node_modules/`, `dist/`, `storage/`, or generated backup files.
- Do not commit secrets, real credentials, `.env` values, SQLite contents, or OTP/payment data.

## Backend conventions

- Add API routes in `backend/routes/api.php`; public auth/recovery routes use named throttle middleware, while protected routes belong under `auth:sanctum` and the required role/account middleware.
- Keep public API handlers in `backend/app/Http/Controllers/Api/`; place admin handlers under `backend/app/Http/Controllers/Api/Admin/`.
- Use Laravel validation, Eloquent, dependency injection, database transactions for multi-row updates, and JSON responses.
- Apply the existing middleware aliases consistently:
  - `account.active` rejects inactive/suspended accounts.
  - `admin` requires an active administrator.
- Never expose credential secrets or sensitive challenge/payment fields. Mask or return configuration state instead.
- For password recovery and OTP flows, preserve generic responses for unknown accounts, expiration checks, attempt limits, proof-use constraints, and token revocation.
- Add schema changes through migrations in `backend/database/migrations/`; update or create Eloquent casts/relations when the schema contract requires it.
- Use the existing `Users`, `hashed` password casts, Sanctum token methods, and Laravel conventions rather than introducing a separate auth implementation.

## Frontend conventions

- Keep route definitions in `frontend/src/main.jsx`.
- Reuse `frontend/src/lib/api.js` for authenticated Axios requests. It adds the `Bearer` token from `sessionStorage.tokoku_token`.
- Reuse `FeedbackProvider` and `CartProvider` for shared feedback and cart behavior.
- Follow the existing JSX style: semantically named components, React hooks, accessible labels, Indonesian user-facing copy, and focused CSS beside the feature.
- Place shared components under `frontend/src/components/`, route-level screens under `frontend/src/pages/`, and API helpers under `frontend/src/lib/`.
- On authentication failures or logout, remove `tokoku_token` from `sessionStorage` consistently.
- Preserve responsive behavior and existing CSS variables/layout patterns; do not replace the UI wholesale unless requested.

## Tests and validation

Run the smallest relevant checks before and after changes.

Backend:
- `cd backend && php artisan test`
- For one test file: `cd backend && php artisan test tests/Feature/PasswordRecoveryTest.php`
- Format changed PHP files with `cd backend && ./vendor/bin/pint <changed-files>` when formatting is needed.

Frontend:
- `cd frontend && npm run build`
- `cd frontend && npm run lint`
- There is currently no frontend test suite.

Baseline:
- Laravel tests pass and the frontend build passes.
- Frontend lint currently reports known issues in `src/App.jsx`, `src/components/CartProvider.jsx`, `src/components/FeedbackProvider.jsx`, `src/pages/AdminApprovalsPanel.jsx`, and `src/pages/CartPage.jsx`. Do not claim a clean lint result unless the issues are resolved. Fix lint issues only when they are caused by or tightly coupled to the requested change.

## Completion checklist

- State which backend and frontend files changed and why.
- Verify route/middleware/test coverage for new or changed API behavior.
- Run relevant backend tests and the frontend build.
- Run frontend lint when frontend code changes; report any remaining baseline failures explicitly.
- Review the final diff for secrets, generated directories, backup files, and unintended unrelated edits.
