# RSPC Results Tabulation System

A results management and tabulation application for the Regional Academic and Skills Development – Regional Schools Press Conference in Caraga Region.

## Stack

- PHP 8.3 and Laravel 13
- MySQL
- Laravel Breeze (Blade and Tailwind CSS)
- Spatie Laravel Permission
- Laravel Excel and DomPDF

## Setup

1. Install PHP 8.3 with the required Laravel extensions, Composer, Node.js, and MySQL.
2. Install PHP dependencies:

   ```sh
   composer install
   ```

3. Copy `.env.example` to `.env`, create the configured MySQL database, set `DB_*` values, and change `RSPC_DEMO_PASSWORD`.
4. Generate the application key and prepare the database:

   ```sh
   php artisan key:generate
   php artisan migrate --seed
   ```

5. Install and run the frontend:

   ```sh
   npm install
   npm run dev
   ```

## Current scope

Steps 1–2 provide the Laravel/Breeze foundation, role-permission support, export dependencies, domain schema and Eloquent relationships, factories, conference catalog, and local demo accounts and entries. Demo accounts and entries are skipped in production.

Local demo accounts are `admin@rspc.local` and `judge01@rspc.local` through `judge05@rspc.local`; all use the `RSPC_DEMO_PASSWORD` value. Replace the placeholder before using these accounts.

## Open questions

- `contest_categories.level_allowed` is stored as a nullable string because the required allowed values and representation were not specified.
- The default overall-placement points (10/7/5) need committee confirmation; they will be configurable.
- Confirm whether the supplied time-deduction bands apply identically to undertime and overtime.
- Criterion maximum scores currently seed as 100 pending confirmation from the official score sheets.
- Event-specific group team sizes and member roles are not fully specified, so demo group entries have no fabricated rosters.
