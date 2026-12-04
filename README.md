# BioLoop Monitoring — SmartBin UCO & Biofuel Feedstock Dashboard

A modern full-stack web application built with **Next.js 14 (App Router)**, **React 18**, **TypeScript**, **Tailwind CSS**, and **MySQL** for monitoring Used Cooking Oil (UCO) SmartBins and biofuel feedstock quality.

## Tech Stack
- **Frontend**: React 18, Next.js 14 (App Router), Tailwind CSS, Lucide React
- **Runtime**: Node.js
- **Database & Backend**: MySQL 8 / MariaDB 10.4+ (`mysql2`) through Next.js API routes

## Getting Started

### 1. Run Locally
```bash
npm install
npm run dev
```
Open [http://localhost:3000](http://localhost:3000) in your browser.

### 2. Set up the MySQL database
1. Start MySQL (XAMPP, MySQL Workbench server, etc.).
2. Run [`database/bioloop_login.sql`](./database/bioloop_login.sql) once (phpMyAdmin -> Import, or `mysql -u root -p < database/bioloop_login.sql`). It creates the `bioloop` database, all tables, and demo data.
3. Copy `.env.example` to `.env.local` and fill in `DB_HOST`, `DB_USER`, `DB_PASSWORD`, `DB_NAME`.
4. `npm install` then `npm run dev`.

Tables: `admins`, `operators`, `advisers`, `donors` (one per login type) and `sessions`. The database is login-only for now.

## Login screens (Donor, Admin, Operator, Adviser)

Each user type has its own login at:

- `/login/donor`
- `/login/admin`
- `/login/operator`
- `/login/adviser`

`/login` redirects to the donor login. "Switch role" on each screen links to the others.

- **Demo accounts** (created by the SQL file - change the passwords): `admin@bioloop.test` / `Admin@12345`, `operator@bioloop.test` / `Operator@12345`, `adviser@bioloop.test` / `Adviser@12345`, `donor@bioloop.test` / `Donor@12345`.
- A login only accepts accounts whose role matches that screen. Sessions are stored in the `sessions` table (httpOnly cookie).
- **Add a user:** `npm run user:add -- operator someone@email.com "Full Name" TheirPassword`
- **Admin verification code:** run `npm run user:totp -- admin@bioloop.test` and add the printed key to an authenticator app. Admins with `totp_enabled = 1` must enter the 6-digit code after the password.
- **Forgot password:** saves a row in `password_reset_requests` (no email is sent). The admin runs `npm run user:reset -- <email> <new password>` and gives the new password to the user.
- **Request access:** saves a row in `access_requests` for the admin to review, then create the account with `npm run user:add`.
- **Need help?** shows support contacts from `NEXT_PUBLIC_SUPPORT_EMAIL` and `NEXT_PUBLIC_SUPPORT_PHONE` in `.env.local`. 
- **After login** every role goes to `/` for now. Change `ROLE_HOME` in `src/lib/loginRoles.ts` once role-specific pages exist.
- Role text lives in `src/lib/loginRoles.ts`; the screen itself is `src/components/auth/LoginView.tsx`.
- Optional: set `NEXT_PUBLIC_SUPPORT_EMAIL` to enable the "Request access" and "Need help?" links.
