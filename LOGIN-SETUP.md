# Login system for tkongmuntutor.com

This starter adds email/password registration, login, logout, session cookies, and a protected example route to a Node.js app using Hostinger MySQL.

## Files

- `package.json`: dependencies and start commands
- `server.js`: Express API and session handling
- `schema.sql`: `users` and `sessions` tables
- `.env.example`: environment variable template
- `public/login.html`: basic login and registration page
- `public/auth.js`: browser code for the forms

## Setup

1. Add these files to the root of the Git repository.
2. Run `npm install`.
3. Create a MySQL database and user in Hostinger.
4. Run `schema.sql` in phpMyAdmin for that database.
5. Copy `.env.example` to `.env` and fill in the exact database connection values from Hostinger.
6. Set a long random `SESSION_SECRET`. Do not commit `.env` to Git.
7. Set the Node.js app start command to `npm start` and redeploy from the `main` branch.
8. Open `/login.html` on the deployed site.

## Important security notes

- Passwords are stored as bcrypt hashes, never as plain text.
- The session cookie is HTTP-only and secure in production.
- Do not expose `DB_PASSWORD` or `SESSION_SECRET` in frontend code.
- Add rate limiting, email verification, password reset, and account recovery before using this for a public production service.
- The starter assumes the app and login page use the same domain, so browser requests use same-origin cookies.

## Protected route example

After login, a request to `GET /api/account` returns a response only when the session is authenticated. Add your own authorization checks before exposing private user data.
