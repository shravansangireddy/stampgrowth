-- Reply-To support for queued mail (contact form admin copy replies to submitter).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='email_queue' AND COLUMN_NAME='reply_to_email');
SET @s := IF(@c=0, 'ALTER TABLE email_queue ADD COLUMN reply_to_email VARCHAR(190) NULL, ADD COLUMN reply_to_name VARCHAR(120) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
