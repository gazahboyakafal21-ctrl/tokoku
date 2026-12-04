# TokoKu project instructions

## Repository map

- This is a two-part marketplace application.
- `backend/` is a Laravel 13 API using PHP 8.3, Sanctum, Eloquent, migrations, and PHPUnit.
- `frontend/` is a React 19 SPA using Vite 8, React Router 7, Axios, and Tailwind CSS 4.
- Run package and application commands from the relevant subdirectory. The repository root is not an npm or Composer package.
- The Vite dev server uses `/api` and `/storage` proxies to `http://127.0.0.1:8000`.
- Vite builds the SPA with root-relative asset URLs into `backend/public/marketplace`, which EthioDeploy serves at the site root. Keep deployment assets synchronized when changing frontend behavior.

## Before changing code

- Read the relevant route, controller, model, migration, frontend page/component, and test before editing.
- Preserve existing JSON response shapes and Indonesian user-facing copy unless the task explicitly changes the contract.
- Keep backend and frontend changes synchronized for API additions or request/response changes.
- Follow existing patterns for authorization, validation, database updates, UI feedback, and session state.
- Use dependencies already in the manifests. Do not add Laravel Boost or new dependencies during routine work.
- Do not edit or delete files under `vendor/`, `node_modules/`, `dist/`, `storage/`, or generated backup/direct evidence directories.
- Do not commit `.env` values, SQLite contents, credentials, OTP/payment data, or generated recovery artifacts.
- Inspect the final diff for secrets and unintended generated files.

## Backend conventions

- Define API routes in `backend/routes/api.php`.
- Public authentication and recovery routes use named throttle middleware. Protected routes use `auth:sanctum`; account-wide restrictions use `account.active`.
- Put public API handlers under `backend/app/Http/Controllers/Api/` and admin handlers under `backend/app/Http/Controllers/Api/Admin/`.
- Put shared business logic in `backend/app/Services/` and domain data in `backend/app/Models/`.
- Use Laravel validation, Eloquent relations/casts, dependency injection, and JSON responses.
- Use database transactions for multi-row updates and for checkout, payment, wallet, voucher, or order state changes.
- Preserve these middleware rules:
  - `account.active` rejects inactive or suspended accounts and can expose `suspension_reason`.
  - `admin` requires an active user with the `admin` role.
  - `seller.shop.active` requires an available seller shop.
- Register middleware aliases in `backend/bootstrap/app.php`; do not duplicate their authorization behavior in controllers.
- Use the existing `User` model, Sanctum tokens, and hashed password casts. Do not introduce a separate authentication implementation.
- Never return or log OTP secrets, payment gateway credentials, full payout numbers, or other sensitive challenge/payment fields. Mask values and retain only the configuration state needed by clients.
- Preserve generic responses for unknown password/phone recovery accounts, expiration checks, attempt limits, proof-use constraints, OTP revocation, and token invalidation.
- Add schema changes through `backend/database/migrations/` and update the corresponding Eloquent casts and relations.
- Keep Laravel web fallback behavior in `backend/routes/web.php`; it excludes `/api/*` and serves `backend/public/marketplace/index.html`.

## Frontend conventions

- Keep route definitions in `frontend/src/main.jsx`.
- Add route-level screens under `frontend/src/pages/`, shared UI under `frontend/src/components/`, and API helpers under `frontend/src/lib/`.
- Reuse `frontend/src/lib/api.js` for authenticated requests. It uses `Bearer` token from `sessionStorage.tokoku_token`.
- On 401 responses or logout, remove `tokoku_token` and dispatch `tokoku-auth-changed`.
- Reuse `FeedbackProvider` for notifications and confirmations, and `CartProvider` for cart state. Reuse the existing context/hooks rather than adding parallel global state.
- Protected routes only guard against a missing token at the router level; backend authorization remains the source of truth.
- Use semantically named React components, hooks, accessible labels, Indonesian copy, and CSS co-located with the feature.
- Preserve responsive behavior, CSS variables, and existing layouts. Do not replace a page wholesale for a localized change.

## Tests and validation

Run the smallest relevant checks before and after changes.

Backend:

- `cd backend && php artisan test`
- One feature file: `cd backend && php artisan test tests/Feature/PasswordRecoveryTest.php`
- One unit file: `cd backend && php artisan test tests/Unit/ShippingCalculatorTest.php`
- Format changed PHP files: `cd backend && ./vendor/bin/pint <changed-files>`

Frontend:

- `cd frontend && npm run build`
- `cd frontend && npm run lint`
- There is currently no frontend test suite.

For frontend production changes, also run `cd frontend && npm run build`; Vite writes `backend/public/marketplace`, which is part of the deployment.

Baseline:

- Laravel tests and the frontend build should pass.
- Frontend lint currently reports known issues in `src/App.jsx`, `src/components/CartProvider.jsx`, `src/components/FeedbackProvider.jsx`, `src/pages/AdminApprovalsPanel.jsx`, and `src/pages/CartPage.jsx`. Report baseline failures explicitly and fix them only if caused by or tightly coupled to the requested change.

## Completion checklist

- State which backend and frontend files changed and why.
- Verify route, middleware, response, migration, and test coverage for API behavior changes.
- Run relevant backend tests and the frontend build.
- Run frontend lint when frontend code changes and report remaining baseline failures.
- Review the final diff for secrets, generated directories, backup files, and unintended unrelated edits.
