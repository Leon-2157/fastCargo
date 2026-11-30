<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ops_tracking_events', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->change();
            $table->decimal('longitude', 10, 7)->nullable()->change();
            $table->timestamp('event_timestamp')->nullable()->useCurrent()->change();
            $table->string('event_type', 50)->nullable();
            $table->string('source', 30)->nullable();
            $table->string('location_source', 30)->nullable();
            $table->string('location_hub_id', 10)->nullable();
            $table->string('location_name')->nullable();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ops_tracking_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('actor_user_id');
            $table->dropColumn(['event_type', 'source', 'location_source', 'location_hub_id', 'location_name', 'actor_role']);
        });
    }
};
