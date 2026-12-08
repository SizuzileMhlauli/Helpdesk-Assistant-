# Help Desk Ticket System (PHP + MySQL)

## Setup (XAMPP)
1. Copy this folder into `htdocs/helpdesk`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin → Import → choose `schema.sql`.
4. Check the DB credentials in `config.php`.
5. Visit http://localhost/helpdesk/register.php

The **first account you register becomes the admin**. Admins can promote others to agent
(via the Users page) so they can see all tickets, assign, reply and change status.

### Upgrading an existing install
If you already have a `helpdesk` database, **don't re-import schema.sql**. Import `migrate_v2.sql` once
instead (phpMyAdmin → `helpdesk` → Import). It adds the new columns/tables and backfills deadlines
for existing tickets. Then replace the PHP files with the new ones.

## Keeping passwords out of git
Put your real database password, `APP_URL` and email keys in `config.local.php` (copy `config.local.example.php`).
It overrides the defaults in `config.php`, and `.gitignore` keeps it out of GitHub. Upload it to your host by hand.

## Features
- **Email notifications** – requester is emailed on staff replies and status changes; agents are emailed
  when a ticket is assigned to them and when the requester replies. Internal notes never send email.
  Set `APP_URL` and the `MAIL_*`/`SMTP_*` values in `config.php`. The default transport is `log`, which writes
  emails to `storage/mail.log` instead of sending, so nothing goes out until you switch `MAIL_TRANSPORT`
  to `'smtp'` (e.g. Gmail: smtp.gmail.com, 587, tls, an app password), or to `'brevo'` on free hosts that block SMTP
  (set `BREVO_API_KEY` and use a sender address you verified in Brevo). Send failures never break the page;
  they are written to `storage/mail.log`.
- **Attachments** – on new tickets and replies (png/jpg/gif/webp/pdf/txt/log/csv/doc(x)/xls(x)/zip, 5 files,
  5 MB each). Stored in `storage/uploads` under random names, served only via `download.php` after a permission
  check. Images are checked against their real content. Keep PHP's `upload_max_filesize`/`post_max_size` at 5 MB or more.
- **Internal notes** – staff choose "Internal note" when replying. Hidden from requesters everywhere
  (page, attachments, emails).
- **SLA and due dates** – every ticket gets a first-response deadline and a due date from its priority
  (`SLA_HOURS` in `config.php`; calendar hours counted from creation). Staff can override the due date on the ticket.
  Open/In Progress tickets past either deadline are flagged on the dashboard (Overdue tile, red rows, `?overdue=1` filter).
  SLA info is shown to staff only.
- **Canned replies** – staff manage them under "Canned replies"; placeholders `{{requester_name}}`,
  `{{agent_name}}`, `{{ticket_id}}`. Pick one on a ticket to insert it into the reply box.
- **Activity log** – staff-only log on each ticket: who created it and who changed status, priority,
  assignee or due date, and when.

## Roles
- **user**: submit tickets, see only their own, reply, close/reopen.
- **agent**: see all tickets, reply, change status/priority, assign.
- **admin**: everything an agent can do, plus manage user roles.

## Security built in
PDO prepared statements, password_hash/verify, CSRF tokens on every form,
output escaping, session ID regeneration on login, role checks on every page.
