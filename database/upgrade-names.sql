-- Run once on a site that was installed before names were kept in parts.
-- New sites do not need it. Existing names are split: first word, last word,
-- and anything between as the middle name. Check them afterwards, before printing certificates.

ALTER TABLE users
  MODIFY name VARCHAR(190) NOT NULL,
  ADD COLUMN first_name VARCHAR(60) NOT NULL DEFAULT '' AFTER name,
  ADD COLUMN middle_name VARCHAR(60) NULL AFTER first_name,
  ADD COLUMN last_name VARCHAR(60) NOT NULL DEFAULT '' AFTER middle_name,
  ADD COLUMN id_number VARCHAR(40) NULL AFTER reg_number;

UPDATE users SET name = TRIM(REGEXP_REPLACE(name, '[[:space:]]+', ' ')) WHERE first_name = '';
UPDATE users SET
  first_name = LEFT(SUBSTRING_INDEX(name, ' ', 1), 60),
  last_name = IF(LOCATE(' ', name) > 0, LEFT(SUBSTRING_INDEX(name, ' ', -1), 60), ''),
  middle_name = NULLIF(LEFT(TRIM(SUBSTRING(name, CHAR_LENGTH(SUBSTRING_INDEX(name, ' ', 1)) + 2,
    GREATEST(0, CHAR_LENGTH(name) - CHAR_LENGTH(SUBSTRING_INDEX(name, ' ', 1)) - CHAR_LENGTH(SUBSTRING_INDEX(name, ' ', -1)) - 2))), 60), '')
WHERE first_name = '';
