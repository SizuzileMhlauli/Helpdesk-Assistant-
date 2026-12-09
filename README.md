# Help Desk Ticketing System

A full-stack help desk for IT support teams, built with plain PHP and MySQL (no framework).
Users submit tickets, and agents and admins reply, assign, prioritise and track them against SLA deadlines.

**Live demo:** https://mlambo-helpdesk.site.je

<!-- Add screenshots: save them in a docs/ folder and uncomment the lines below.
![Ticket list](docs/tickets.png)
![Ticket view](docs/ticket.png)
-->

## Features
- **Role-based access:** users see only their own tickets; agents handle all tickets; admins also manage users
- **Ticket workflow:** priorities, statuses, assignment, threaded replies and internal notes hidden from requesters
- **SLA tracking:** first-response and resolution deadlines based on priority, with overdue tickets flagged on the dashboard
- **File attachments:** type, size and content checks, random stored names, downloads gated by a permission check
- **Canned replies:** saved answers that fill in the requester's name, the agent's name and the ticket number
- **Activity log:** a record of who changed status, priority, assignee or due date, and when
- **Email notifications:** sent through the Brevo API on assignment, replies and status changes

## Tech
PHP 8 · MySQL · PDO · Brevo transactional email API (cURL) · HTML/CSS · vanilla JavaScript

## Security
PDO prepared statements · `password_hash` / `password_verify` · CSRF tokens on every form ·
output escaping · session ID regeneration on login · role checks on every page · uploads stored outside direct web access

## Run it locally (XAMPP)
1. Copy the `helpdesk` folder into `htdocs`.
2. Start Apache and MySQL, then import `helpdesk/schema.sql` in phpMyAdmin.
3. Register at `http://localhost/helpdesk/register.php`. The first account becomes the admin.
4. For real emails, copy `config.local.example.php` to `config.local.php` and add your Brevo API key
   and verified sender. By default emails are written to `storage/mail.log`.

## Deployment
Deployed on free shared hosting (InfinityFree) with a MySQL database, configured through a git-ignored
`config.local.php` so no secrets are committed.

Built by Sizuzile Mhlauli.