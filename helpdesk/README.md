# Help Desk Ticket System (PHP + MySQL)

## Setup (XAMPP)
1. Copy this folder into `htdocs/helpdesk`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin → Import → choose `schema.sql`.
4. Check the DB credentials in `config.php`.
5. Visit http://localhost/helpdesk/register.php

The **first account you register becomes the admin**. Admins can promote others to agent
(via the Users page) so they can see all tickets, assign, reply and change status.

## Roles
- **user**: submit tickets, see only their own, reply, close/reopen.
- **agent**: see all tickets, reply, change status/priority, assign.
- **admin**: everything an agent can do, plus manage user roles.

## Security built in
PDO prepared statements, password_hash/verify, CSRF tokens on every form,
output escaping, session ID regeneration on login, role checks on every page.
