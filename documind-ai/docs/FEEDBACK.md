# Feedback system

Visitors and signed-in users can send feedback from the landing page and from
the dashboard ("Give Feedback"). A private inbox lets the platform
administrator review it.

## Configuration

| Variable | Purpose |
|---|---|
| `PLATFORM_ADMIN_USER_IDS` | Comma-separated numeric IDs of **existing** accounts allowed to open the Feedback inbox. Empty (the default) means **nobody**. |
| `FEEDBACK_NOTIFICATION_EMAIL` | Where a short email is sent for each submission. Independent of the setting above; empty disables notifications (feedback is still stored). Needs the Brevo setup in `EMAIL.md` in production. |

### Why user IDs, not emails

Email verification is not enabled, so an email address is neither proven nor
fixed. A user ID is assigned by the database, never reused, and cannot be chosen
at registration or changed through a profile update, so no request can create or
become an administrator. Workspace roles (owner/admin/member/viewer) never grant
platform access. Invalid entries (`abc`, `-1`, `0`, `1.5`, emails) are ignored.

The check is enforced on the server (`FeedbackPolicy` / `User::isPlatformAdmin()`)
for every inbox request. The dashboard only hides the menu entry based on the
server's answer (`is_platform_admin` from `/auth/user`).

## Finding your account ID without exposing anything else

Only select **your own row** and **only the id column**. Never run `select *`
on `users` (it contains password hashes) and never list other users.

**Production (Neon):** open the Neon console > your project > SQL Editor, run:

```sql
SELECT id FROM users WHERE email = 'your-login-email@example.com';
```

Use the single number returned as `PLATFORM_ADMIN_USER_IDS` in the Render
dashboard (Environment), then redeploy/restart.

**Local:**

```bash
php artisan tinker --execute="echo App\Models\User::where('email', 'you@example.com')->value('id');"
```

If you have not registered the administrator account yet, register it first and
then look up its ID.

## Local testing

```bash
# Feedback, authorization and escalation regression tests
php artisan test --filter=FeedbackTest

# Whole suite and production build
php artisan test
npm run build
```

Manual check (local `.env`): set `PLATFORM_ADMIN_USER_IDS=<your local id>`,
leave `FEEDBACK_NOTIFICATION_EMAIL` empty (or `MAIL_MAILER=log`), then restart
`php artisan serve`. Open `/dashboard?tab=feedback` as that user; any other
account gets no menu entry and `403` from `/platform/feedback`.
