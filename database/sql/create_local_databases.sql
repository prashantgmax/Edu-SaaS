-- ---------------------------------------------------------------------------
-- EAMS — local development database setup (MySQL 8.0+)
--
-- Template only. scripts/setup-local-db.ps1 writes
-- create_local_databases.local.sql (git-ignored) from it, with the .env
-- password substituted for __EAMS_APP_PASSWORD__ (SQL-escaped), and
-- scripts/run-local-db-sql.ps1 runs that file once as a MySQL administrator.
--
-- Safe to re-run on an existing setup:
--   * CREATE ... IF NOT EXISTS never changes an existing database or user.
--   * GRANT only adds privileges; it never removes any.
--   * The ALTER USER block (which CHANGES the password) is removed from the
--     generated file unless setup-local-db.ps1 is run with
--     -ResetUserPassword or -RotatePassword.
--
-- Development only: the app user gets full rights on the two EAMS schemas
-- so it can run migrations. Production uses separate least-privilege users
-- (migrator vs runtime; INSERT/SELECT only on ballot tables) — see
-- docs/SECURITY.md and docs/DEPLOYMENT.md (later phases).
-- ---------------------------------------------------------------------------

-- Make string escaping deterministic: the password literal below is escaped
-- for backslash-escape mode.
SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'NO_BACKSLASH_ESCAPES', '');

CREATE DATABASE IF NOT EXISTS `eams`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `eams_testing`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'eams_app'@'localhost' IDENTIFIED BY '__EAMS_APP_PASSWORD__';

-- @@RESET_PASSWORD_BEGIN
-- Sets eams_app's password to the value currently in .env.
ALTER USER 'eams_app'@'localhost' IDENTIFIED BY '__EAMS_APP_PASSWORD__';
-- @@RESET_PASSWORD_END

GRANT ALL PRIVILEGES ON `eams`.*         TO 'eams_app'@'localhost';
GRANT ALL PRIVILEGES ON `eams_testing`.* TO 'eams_app'@'localhost';

SELECT 'EAMS databases and eams_app user are ready.' AS result;
