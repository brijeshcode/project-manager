# Project Manager

Web app for freelancers and small agencies. It covers project delivery, client billing and the books in one place.

## Features

- **Projects**: modules, tasks and subtasks, a per-project kanban board, sprints, checklists, time logging and budgets (fixed or hourly)
- **Clients**: client records, statement ledger and a client portal with per-client visibility controls
- **Billing**: invoices (PDF and email), payments with exchange rates and TDS, recurring charges, multi-currency with a local-currency view
- **Finance**: expenses, a tax page (TDS per financial year) and a dashboard with income trends
- **Team**: roles and permissions, weekly capacity, a project resources vault (encrypted)
- **Settings**: currencies, task types, labels, branding and system preferences

## Stack

Laravel 13 (PHP 8.3+), Livewire 3, Tailwind CSS, Vite, spatie/laravel-permission and Pest.

## Setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build        # or: npm run dev
php artisan serve
```

## Tests

```bash
php artisan test
```

## Deploy (shared hosting)

Run `npm run build` locally and upload `public/build/` (it is gitignored). On the server:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Point the web root at `public/`.
