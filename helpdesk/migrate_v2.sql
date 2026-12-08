-- Upgrade an EXISTING help desk database to the new feature set
-- (attachments, internal notes, SLA/due dates, activity log, canned replies).
--
-- Run this ONCE in phpMyAdmin (select the `helpdesk` database -> Import / SQL tab).
-- New installs do not need it: schema.sql already contains everything.

USE helpdesk;

ALTER TABLE tickets
  ADD COLUMN response_due DATETIME NULL AFTER status,
  ADD COLUMN due_at DATETIME NULL AFTER response_due,
  ADD COLUMN first_response_at DATETIME NULL AFTER due_at;

ALTER TABLE comments
  ADD COLUMN is_internal TINYINT(1) NOT NULL DEFAULT 0 AFTER body;

CREATE TABLE IF NOT EXISTS attachments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  comment_id INT NULL,
  user_id INT NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name CHAR(32) NOT NULL,
  mime VARCHAR(100) NOT NULL,
  size INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS ticket_activity (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  user_id INT NULL,
  action VARCHAR(30) NOT NULL,
  old_value VARCHAR(255) NULL,
  new_value VARCHAR(255) NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (ticket_id, created_at),
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS canned_replies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  body TEXT NOT NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO canned_replies (title, body) VALUES
('Request more information',
 'Hi {{requester_name}},\n\nThanks for contacting IT support about ticket #{{ticket_id}}. To investigate further, could you please send us:\n- A screenshot of the problem or error message\n- When it started happening\n- Anything you changed just before it began\n\nKind regards,\n{{agent_name}}'),
('Password reset steps',
 'Hi {{requester_name}},\n\nI have reset your password. Please sign in with the temporary password we sent separately and choose a new one straight away. If you are still locked out, reply here and I will help.\n\nKind regards,\n{{agent_name}}'),
('Issue resolved - please confirm',
 'Hi {{requester_name}},\n\nWe believe ticket #{{ticket_id}} is now resolved. Please try again and let us know if everything works. If we do not hear back, we will close the ticket in a few days.\n\nKind regards,\n{{agent_name}}');

-- Backfill SLA deadlines for tickets that already exist (same hours as SLA_HOURS in config.php;
-- edit the numbers below if you change them there). Deadlines count from the ticket's created date.
UPDATE tickets SET
  response_due = DATE_ADD(created_at, INTERVAL CASE priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 4 WHEN 'medium' THEN 8 ELSE 24 END HOUR),
  due_at       = DATE_ADD(created_at, INTERVAL CASE priority WHEN 'urgent' THEN 8 WHEN 'high' THEN 24 WHEN 'medium' THEN 72 ELSE 120 END HOUR);

-- Treat the first existing staff reply as the first response.
UPDATE tickets t SET first_response_at = (
  SELECT MIN(c.created_at) FROM comments c JOIN users u ON u.id = c.user_id
  WHERE c.ticket_id = t.id AND u.role IN ('agent','admin') AND c.user_id <> t.user_id
);
