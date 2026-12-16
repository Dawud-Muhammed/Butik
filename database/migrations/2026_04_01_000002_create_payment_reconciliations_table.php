<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->unique('reconciliations_payment_uq')->constrained('payments', 'id', 'reconciliations_payment_fk')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users', 'id', 'reconciliations_actor_fk')->restrictOnDelete();
            $table->string('reference')->unique('reconciliations_reference_uq');
            $table->string('evidence');
            $table->string('mime');
            $table->timestamp('created_at');
        });
        DB::statement('CREATE TRIGGER preserve_reconciliations BEFORE DELETE OR UPDATE ON payment_reconciliations FOR EACH ROW EXECUTE FUNCTION butik_protect_history()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS preserve_reconciliations ON payment_reconciliations');
        Schema::dropIfExists('payment_reconciliations');
    }
};
