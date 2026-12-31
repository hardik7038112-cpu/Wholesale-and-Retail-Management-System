-- Run this ONCE on an EXISTING database (phpMyAdmin -> wrms -> SQL tab).
-- New installs don't need it, db/init.sql already has the single wholesaler.
--
-- What it does:
--   1. keeps hardikshrestha10@gmail.com as the only wholesaler. His password is NOT touched.
--      (If that email isn't in the database yet, the oldest wholesaler account is renamed to it
--       and keeps its own password.)
--   2. moves every product and order of the other wholesalers to him
--   3. deletes the other wholesaler accounts

USE wrms;

SET @keep := (SELECT id FROM users WHERE email = 'hardikshrestha10@gmail.com' AND role = 'wholesaler' LIMIT 1);
SET @keep := IFNULL(@keep, (SELECT id FROM (SELECT id FROM users WHERE role = 'wholesaler' ORDER BY id LIMIT 1) AS t));

UPDATE users SET email = 'hardikshrestha10@gmail.com', status = 'approved' WHERE id = @keep;

UPDATE products SET wholesaler_id = @keep WHERE wholesaler_id <> @keep;
UPDATE orders   SET wholesaler_id = @keep WHERE wholesaler_id <> @keep;

DELETE FROM users WHERE role = 'wholesaler' AND id <> @keep;

SELECT id, name, email, role, status FROM users WHERE role = 'wholesaler';
