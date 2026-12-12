<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PBI-24: status layanan pelanggan (aktif / terputus).
     * Dipisah dari kolom `status` meter (active/inactive/broken) karena
     * kolom itu menunjukkan kondisi fisik meter, bukan status layanan.
     */
    public function up(): void
    {
        Schema::table('water_meters', function (Blueprint $table) {
            $table->enum('service_status', ['active', 'disconnected'])->default('active')->after('status');
            $table->timestamp('service_status_changed_at')->nullable()->after('service_status');
            $table->string('service_status_note')->nullable()->after('service_status_changed_at');
        });

        Schema::create('service_status_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('water_meter_id')->constrained()->cascadeOnDelete();
            $table->enum('action', ['disconnect', 'reconnect']);
            $table->enum('from_status', ['active', 'disconnected']);
            $table->enum('to_status', ['active', 'disconnected']);
            $table->string('note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_status_logs');

        Schema::table('water_meters', function (Blueprint $table) {
            $table->dropColumn(['service_status', 'service_status_changed_at', 'service_status_note']);
        });
    }
};
