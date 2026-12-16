<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issued_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained('branches', 'id', 'document_branch_fk')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users', 'id', 'document_customer_fk')->restrictOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('orders', 'id', 'document_order_fk')->restrictOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained('appointments', 'id', 'document_visit_fk')->restrictOnDelete();
            $t->foreignId('roll_id')->nullable()->constrained('cloth_rolls', 'id', 'document_roll_fk')->restrictOnDelete();
            $t->string('kind', 32);
            $t->string('number')->unique('document_number_uq');
            $t->jsonb('snapshot');
            $t->timestamp('created_at');
            foreach (['order_id', 'appointment_id', 'roll_id'] as $source) {
                $t->index($source, 'document_'.$source.'_idx');
            }
        });
        DB::statement('ALTER TABLE issued_documents ADD CONSTRAINT document_one_source CHECK (num_nonnulls(order_id, appointment_id, roll_id) = 1)');
        DB::statement('CREATE TRIGGER preserve_documents BEFORE DELETE OR UPDATE ON issued_documents FOR EACH ROW EXECUTE FUNCTION butik_protect_history()');
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS preserve_documents ON issued_documents');
        Schema::dropIfExists('issued_documents');
    }
};
