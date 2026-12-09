<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('collection_status', 20)->default('collected')->after('payment_status');
            $table->timestamp('collected_at')->nullable()->after('collection_status');
            $table->foreignId('collected_by')->nullable()->after('collected_at')->constrained('users')->nullOnDelete();
            $table->index('collection_status');
        });

        // Existing active ('Partial') layaways default to 'pending' (Held in Store / Not Taken)
        DB::table('sales')
            ->where('payment_status', 'Partial')
            ->update([
                'collection_status' => 'pending',
                'collected_at' => null,
                'collected_by' => null,
            ]);
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropForeign(['collected_by']);
            $table->dropIndex(['collection_status']);
            $table->dropColumn(['collection_status', 'collected_at', 'collected_by']);
        });
    }
};
