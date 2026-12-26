# ProcureFlow Enterprise — MVP Starter

A procurement-management MVP starter for learning and portfolio development.

## What is included
- React + TypeScript + Vite frontend
- Responsive procurement dashboard
- Purchase request creation, filtering, status changes and local persistence
- Supplier directory and sample supplier data
- Laravel API starter structure (routes, migration, model, controller)
- Product/architecture notes and implementation roadmap

## Important status
This package is a **working frontend MVP prototype plus a Laravel backend starter**, not a finished production SaaS.
The frontend currently uses browser localStorage demo data. The Laravel API files are a starting point and must be integrated into a fresh Laravel installation, then completed, configured and tested.
No real authentication, tenant isolation, financial ledger, email delivery, PDF generation or production deployment is claimed as complete.

## Requirements
- Node.js 20+
- PHP 8.2+
- Composer 2
- MySQL 8+
- Laravel 11/12 compatible environment

## Run the frontend
```bash
cd frontend
npm install
npm run dev
```
Open the Vite URL shown in the terminal.

## Prepare the Laravel backend
Create a fresh Laravel application in `backend` (or create it in a sibling folder and merge the provided files):
```bash
composer create-project laravel/laravel backend
cd backend
composer require laravel/sanctum
php artisan install:api
```
Copy the supplied `backend/app`, `backend/database`, and `backend/routes` files into the Laravel project, reviewing conflicts before overwriting.
Configure `.env` for MySQL, then:
```bash
php artisan migrate
php artisan serve
```

## Project structure
```text
ProcureFlow-Enterprise/
├── frontend/
│   ├── src/
│   │   ├── components/
│   │   ├── data/
│   │   ├── types/
│   │   ├── App.tsx
│   │   └── main.tsx
│   └── package.json
├── backend/
│   ├── app/Http/Controllers/Api/
│   ├── app/Models/
│   ├── database/migrations/
│   └── routes/api.php
└── docs/
```

## Next engineering milestones
1. Integrate Laravel and connect the frontend to `/api/v1`.
2. Implement Sanctum SPA authentication and organization membership.
3. Enforce organization-level tenant isolation in every query and policy.
4. Implement approval workflow snapshots and immutable approval history.
5. Implement budget ledger with database transactions and row locks.
6. Add supplier quotations, purchase orders, delivery receiving and PDFs.
7. Add automated tests, CI, security review, backups and deployment.

## Money and security rules
- Never use floating-point arithmetic for money.
- Recalculate totals on the server.
- Enforce permissions on the server; hiding buttons is not authorization.
- Scope every tenant-owned record to the authenticated organization.
- Use database transactions for approval and budget mutations.
