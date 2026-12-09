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

Steps 1–4 provide the Laravel/Breeze foundation, role-permission support, export dependencies, domain schema and Eloquent relationships, factories, conference catalog, local demo accounts and entries, persisted per-contest/per-phase blind codes, and pure tabulation services. Demo accounts and entries are skipped in production.

Local demo accounts are `admin@rspc.local` and `judge01@rspc.local` through `judge05@rspc.local`; all use the `RSPC_DEMO_PASSWORD` value. Replace the placeholder before using these accounts.

Each entry receives a distinct blind code per contest and phase, such as `P1-E0001-0010`. The event segment uses the contest ID; individual contests receive codes for phases 1–3, while group and school-paper contests use phase 1. Suffixes are unique within each contest and phase and are randomly assigned from `0001`–`0060`.

The tabulation services validate weighted criterion sets, average weighted scores across judges for phase ranks, calculate individual three-phase rank sums and tie-breaks, sum group judge ranks, resolve disqualifications, compute time deductions, and build division standings. Unresolved individual ties are flagged for committee decisions. Placement points are configured in `config/tabulation.php` (default 10/7/5). Time deduction results identify whether the deduction applies to the time criterion or overall score; persistence and score-entry workflows will be added in later steps.

## Open questions

- `contest_categories.level_allowed` is stored as a nullable string because the required allowed values and representation were not specified.
- The default overall-placement points (10/7/5) need committee confirmation; they are configurable.
- Criterion maximum scores currently seed as 100 pending confirmation from the official score sheets.
- Event-specific group team sizes and member roles are not fully specified, so demo group entries have no fabricated rosters.
- The phase-code event segment currently uses the contest ID (for example, `E0001`); replace it if the committee supplies official event codes.
