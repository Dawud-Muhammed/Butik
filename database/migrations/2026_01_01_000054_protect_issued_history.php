<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION butik_protect_history() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% history is append-only', TG_TABLE_NAME USING ERRCODE = '23514';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER preserve_stock_history BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_audit BEFORE UPDATE OR DELETE ON audit_entries
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_order_events BEFORE UPDATE OR DELETE ON order_events
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_appointment_events BEFORE UPDATE OR DELETE ON appointment_events
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_workshop_events BEFORE UPDATE OR DELETE ON workshop_events
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_cloth_movements BEFORE UPDATE OR DELETE ON cloth_movements
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_order_returns BEFORE UPDATE OR DELETE ON order_returns
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_tailor_quotes BEFORE UPDATE OR DELETE ON tailor_quotes
                FOR EACH ROW EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_settled_payments BEFORE UPDATE OR DELETE ON payments
                FOR EACH ROW WHEN (OLD.status IN ('verified','rejected','correction')) EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_paid_refunds BEFORE UPDATE OR DELETE ON refunds
                FOR EACH ROW WHEN (OLD.status IN ('refunded','declined')) EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_published_brand BEFORE UPDATE OR DELETE ON brand_versions
                FOR EACH ROW WHEN (OLD.published_at IS NOT NULL) EXECUTE FUNCTION butik_protect_history();

            CREATE TRIGGER preserve_verified_measurement BEFORE UPDATE OR DELETE ON measurement_sets
                FOR EACH ROW WHEN (OLD.verified_at IS NOT NULL) EXECUTE FUNCTION butik_protect_history();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS preserve_stock_history ON stock_movements;
            DROP TRIGGER IF EXISTS preserve_audit ON audit_entries;
            DROP TRIGGER IF EXISTS preserve_order_events ON order_events;
            DROP TRIGGER IF EXISTS preserve_appointment_events ON appointment_events;
            DROP TRIGGER IF EXISTS preserve_workshop_events ON workshop_events;
            DROP TRIGGER IF EXISTS preserve_cloth_movements ON cloth_movements;
            DROP TRIGGER IF EXISTS preserve_order_returns ON order_returns;
            DROP TRIGGER IF EXISTS preserve_tailor_quotes ON tailor_quotes;
            DROP TRIGGER IF EXISTS preserve_settled_payments ON payments;
            DROP TRIGGER IF EXISTS preserve_paid_refunds ON refunds;
            DROP TRIGGER IF EXISTS preserve_published_brand ON brand_versions;
            DROP TRIGGER IF EXISTS preserve_verified_measurement ON measurement_sets;
            DROP FUNCTION IF EXISTS butik_protect_history();
            SQL);
    }
};
