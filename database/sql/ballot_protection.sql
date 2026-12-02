-- ----------------------------------------------------------------------------
-- EAMS - database protection of ballots (SRS 11.2, Phase 17)
--
-- TEMPLATE. Not a migration and not run by the application: with the binary log
-- on, MySQL lets only a database administrator create triggers. The DBA runs it
-- once per environment, connected to the EAMS schema, after `php artisan migrate`
-- and before the first election. See docs/VOTING_AND_BALLOT_SECRECY.md.
--
-- Nothing here reads, adds or changes a row. DELIMITER is a command of the mysql
-- command-line client (and of MySQL Workbench).
-- ----------------------------------------------------------------------------

DELIMITER $$

-- 1. Nobody changes or removes a ballot, not even by mistake.
CREATE TRIGGER ballot_records_no_update BEFORE UPDATE ON ballot_records
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ballots cannot be changed'$$

CREATE TRIGGER ballot_records_no_delete BEFORE DELETE ON ballot_records
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ballots cannot be deleted'$$

-- 2. A seal is made once. Only the time of its last verification may be noted.
CREATE TRIGGER ballot_box_seals_no_change BEFORE UPDATE ON ballot_box_seals
    FOR EACH ROW
    BEGIN
        IF NEW.id <> OLD.id OR NEW.election_id <> OLD.election_id OR NEW.election_position_id <> OLD.election_position_id
            OR NEW.ballot_count <> OLD.ballot_count OR NEW.digest <> OLD.digest OR NEW.algorithm <> OLD.algorithm OR NEW.sealed_at <> OLD.sealed_at THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A ballot box seal cannot be changed';
        END IF;
    END$$

CREATE TRIGGER ballot_box_seals_no_delete BEFORE DELETE ON ballot_box_seals
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A ballot box seal cannot be deleted'$$

-- 3. A vote is recorded once and never taken back.
CREATE TRIGGER voter_participations_no_change BEFORE UPDATE ON voter_participations
    FOR EACH ROW
    BEGIN
        IF OLD.has_voted = 1 OR NEW.has_voted <> 1 OR NEW.id <> OLD.id OR NEW.member_id <> OLD.member_id
            OR NEW.election_id <> OLD.election_id OR NEW.election_position_id <> OLD.election_position_id THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A recorded participation cannot be changed';
        END IF;
    END$$

CREATE TRIGGER voter_participations_no_delete BEFORE DELETE ON voter_participations
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A recorded participation cannot be deleted'$$

DELIMITER ;

-- ----------------------------------------------------------------------------
-- 4. Least privilege (adapt names; Phase 37, together with the deployment).
--
-- TRUNCATE and DROP do not run triggers, so the account of the application must
-- not be allowed to use them. Use two accounts:
--
--   * migrations: an account of the DBA, used only during deployment;
--   * application: table by table, for example
--
--       GRANT SELECT, INSERT                 ON eams.ballot_records        TO 'eams_app'@'app-host';
--       GRANT SELECT, INSERT                 ON eams.ballot_options        TO 'eams_app'@'app-host';
--       GRANT SELECT, INSERT                 ON eams.ballot_box_seals      TO 'eams_app'@'app-host';
--       GRANT UPDATE (verified_at, updated_at) ON eams.ballot_box_seals    TO 'eams_app'@'app-host';
--       GRANT SELECT, INSERT, UPDATE         ON eams.voter_participations  TO 'eams_app'@'app-host';
--       GRANT SELECT, INSERT, UPDATE, DELETE ON eams.<every other table>   TO 'eams_app'@'app-host';
--
-- A grant on the whole schema (ALL PRIVILEGES ON eams.*) would override them.
-- Nobody else needs to read ballot_records: not reporting, not support.
-- ----------------------------------------------------------------------------
