# Email delivery

DocuMind AI sends one kind of email today: workspace invitations. Any other
Laravel mail or notification (password reset, email verification) uses the
same configured mailer, so it works with either transport below.

| Environment | `MAIL_MAILER` | Why |
| --- | --- | --- |
| Local development | `smtp` (Gmail) or `log` | SMTP ports are open on your machine. |
| Production on Render Free | `brevo` | Render Free blocks outbound SMTP ports 25, 465 and 587. Brevo's HTTPS API uses port 443. |
| Automated tests | `array` (forced) | Tests never reach a mail server; Brevo requests are faked. |

## Brevo account setup

1. Create a free account at <https://www.brevo.com>. The free plan (about
   300 emails a day) is enough; do not upgrade or add billing.
2. **Verify a sender.** Brevo, *Senders, domains & dedicated IPs*, *Senders*,
   *Add a sender*: enter the name and the address that will appear in
   `From`. Brevo emails a code to that address; enter it. Brevo only sends
   mail whose `From` is a verified sender, so this address must equal
   `MAIL_FROM_ADDRESS`. An unverified sender makes the API answer
   `400 invalid_parameter` or `401`.
3. **Recommended: authenticate your own domain** (same page, *Domains*): add
   the DKIM and Brevo-code TXT records Brevo shows, plus a DMARC record. A
   sender on a free mailbox domain such as `gmail.com` can be verified, but
   gmail.com's DMARC policy makes inbox delivery unreliable (spam folder or
   rejection). A sender on your own authenticated domain delivers reliably.
4. **Create an API key**: *SMTP & API*, *API keys*, *Generate a new API key*.
   Copy the `xkeysib-...` value once; it is not shown again. Never commit it.
5. **IP restriction**: *Security*, *Authorized IPs*. Leave restriction
   deactivated, or Brevo rejects requests from Render's changing outbound
   addresses with `401 unauthorized`.

## Render environment variables

Set these on the Render web service (*Environment*), then redeploy:

| Variable | Value |
| --- | --- |
| `MAIL_MAILER` | `brevo` |
| `BREVO_API_KEY` | the `xkeysib-...` key (secret) |
| `MAIL_FROM_ADDRESS` | the verified sender, for example `noreply@yourdomain.com` |
| `MAIL_FROM_NAME` | `DocuMind AI` |
| `APP_URL` | the public HTTPS URL, so invitation links point to the right host |

Optional: `BREVO_TIMEOUT` (seconds, default 10) and `BREVO_API_ENDPOINT`.
`MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` and `MAIL_PASSWORD` are not used by
the `brevo` mailer and can be removed.

## Local development with Gmail

In `.env`: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`,
`MAIL_SCHEME=smtp`, `MAIL_USERNAME` your address, `MAIL_PASSWORD` a Google app
password (not your login password), `MAIL_FROM_ADDRESS` the same address.
Real emails are sent, so use your own addresses only. The test suite forces
`MAIL_MAILER=array` and refuses to run with a real mailer.

## Verifying and troubleshooting

Invite your own address from *Workspace Tools*, then check *Transactional*,
*Logs* in Brevo. A failed send revokes the invitation and shows "Invitation
email could not be sent"; the application log has a `mail.brevo_failed` entry
with only the HTTP status and Brevo's short error code.

| Log entry | Meaning |
| --- | --- |
| `http_status 401`, `unauthorized` | wrong or revoked key, or IP restriction is on |
| `http_status 400`, `invalid_parameter` | sender not verified, or malformed address |
| `http_status 402` / `permission_denied` | account not activated or plan limit |
| `mail.brevo_unreachable` | network failure; retried once |
