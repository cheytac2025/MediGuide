<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Database-level append-only guards for MySQL and MariaDB.
 *
 * These triggers block application accounts that still have UPDATE on
 * audit_chain_state from rewinding it, and block UPDATE or DELETE on
 * audit_events. A privileged administrator can drop the triggers.
 * They are not absolute immutability. SQLite tests skip them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_block_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_block_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_chain_state_block_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_chain_state_block_rewind');

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_events_block_update
            BEFORE UPDATE ON audit_events
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_events_block_delete
            BEFORE DELETE ON audit_events
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_chain_state_block_delete
            BEFORE DELETE ON audit_chain_state
            FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit chain state cannot be deleted'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER audit_chain_state_block_rewind
            BEFORE UPDATE ON audit_chain_state
            FOR EACH ROW
            BEGIN
                IF NEW.last_sequence < OLD.last_sequence THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit chain state cannot move backward';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_block_update');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_block_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_chain_state_block_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_chain_state_block_rewind');
    }
};
