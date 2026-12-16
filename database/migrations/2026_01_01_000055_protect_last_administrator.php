<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The check spans rows. Serialize contenders before counting the remaining active owners.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION butik_retain_owner() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.active AND NEW.kind = 'owner' THEN
                    RETURN NEW;
                END IF;

                PERFORM pg_advisory_xact_lock(427103, 4);
                IF NOT EXISTS (SELECT 1 FROM users WHERE kind = 'owner' AND active AND id <> OLD.id) THEN
                    RAISE EXCEPTION 'Keep at least one active administrator' USING ERRCODE = '23514';
                END IF;
                IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER users_retain_owner BEFORE UPDATE OF kind, active OR DELETE ON users
                FOR EACH ROW WHEN (OLD.kind = 'owner' AND OLD.active)
                EXECUTE FUNCTION butik_retain_owner();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS users_retain_owner ON users');
        DB::statement('DROP FUNCTION IF EXISTS butik_retain_owner()');
    }
};
