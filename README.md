# SplitBill

SplitBill is a PHP + MySQL expense-sharing application for managing groups, shared expenses, balances, and settlements.

## Project structure

- `index.php` — public landing page for guests
- `login.php` / `register.php` — authentication screens
- `dashboard.php` — overview of balances, groups, recent expenses, and recent payments
- `groups.php` — group creation, membership, and admin actions
- `expenses.php` — expense creation, filtering, search, and list view
- `expense_detail.php` — detailed expense information and delete flow
- `payments.php` — payment recording and history
- `profile.php` — profile and password updates
- `auth.php` — authentication helpers and access checks
- `config/db.php` — MySQL database connection
- `includes/` — shared header, footer, and app shell
- `assets/css/` — design system and page styling
- `assets/js/app.js` — mobile nav, password toggles, and small UI helpers
- `database/schema.sql` — database schema

## Frontend architecture

The UI is organized into a reusable CSS system:

- `assets/css/variables.css` — color palette, spacing, typography, and design tokens
- `assets/css/base.css` — resets, typography, baseline styling, forms, utilities
- `assets/css/layout.css` — app shell, sidebar, content grid, page structure
- `assets/css/components.css` — cards, buttons, badges, tables, alerts, empty states
- `assets/css/pages.css` — page-specific layouts such as auth, dashboard, groups, expenses
- `assets/css/responsive.css` — breakpoints for desktop, tablet, and mobile

## Local setup

1. Install XAMPP (or another local PHP + MySQL stack) and start Apache and MySQL.
2. Place the project under `C:/xampp/htdocs/SplitBill` so that it is served from `http://localhost/SplitBill/`.
3. Create a MySQL database named `splitbill`.
4. Import `database/schema.sql` into the database.
5. Make sure the database credentials in `config/db.php` match your local setup.
6. Visit `http://localhost/SplitBill/` in the browser.

## Authentication and security

- Sessions are used for login state.
- CSRF-style tokens are checked for login, registration, logout, and other sensitive actions.
- Passwords are hashed using PHP's `password_hash()` and verified with `password_verify()`.
- Access checks for groups and expenses are enforced server-side in PHP.

## Notes

- Money is stored in minor units (cents) in the database and converted to display values when rendered.
- The design keeps all backend logic, database queries, and business rules intact while modernizing the interface.
- The front-end keeps links and actions connected to real application routes and real data only.