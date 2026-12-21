<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tariff_categories', function (Blueprint $table) {
            $table->decimal('abonemen', 12, 2)->default(0);
        });
        Schema::create('customer_group_tariffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_group_id')->constrained('tariff_categories')->restrictOnDelete();
            $table->unsignedInteger('min_usage');
            $table->unsignedInteger('max_usage')->nullable();
            $table->decimal('price_per_m3', 12, 2);
            $table->timestamps();
            $table->unique(['customer_group_id', 'min_usage']);
        });
        Schema::create('customer_group_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('old_group_id')->nullable()->constrained('tariff_categories')->restrictOnDelete();
            $table->foreignId('new_group_id')->constrained('tariff_categories')->restrictOnDelete();
            $table->date('effective_period');
            $table->date('end_period')->nullable();
            $table->text('notes');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'effective_period']);
            $table->index('new_group_id');
        });
        Schema::create('customer_group_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('old_group_id')->constrained('tariff_categories')->restrictOnDelete();
            $table->foreignId('new_group_id')->constrained('tariff_categories')->restrictOnDelete();
            $table->date('effective_period');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('change_reason');
            $table->dateTime('changed_at');
            $table->timestamps();
            $table->index('user_id');
            $table->index('changed_by');
            $table->index('changed_at');
        });

        // Existing customers receive a starting history row based on the category already assigned.
        if (Schema::hasColumn('users', 'tariff_category_id')) {
            DB::table('users')->where('role', 'masyarakat')->whereNotNull('tariff_category_id')->get()->each(function ($user) {
                $meter = DB::table('water_meters')->where('user_id', $user->id)->orderBy('id')->first();
                $registered = $meter?->installed_at ? Carbon::parse($meter->installed_at)->startOfMonth()->toDateString() : now()->startOfMonth()->toDateString();
                $actor = DB::table('users')->where('role', 'bendahara')->orderBy('id')->value('id') ?? $user->id;
                DB::table('customer_group_histories')->insert([
                    'user_id' => $user->id, 'old_group_id' => null, 'new_group_id' => $user->tariff_category_id,
                    'effective_period' => $registered, 'end_period' => null, 'notes' => 'Pendaftaran awal',
                    'changed_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_group_audit_logs');
        Schema::dropIfExists('customer_group_histories');
        Schema::dropIfExists('customer_group_tariffs');
        Schema::table('tariff_categories', fn (Blueprint $table) => $table->dropColumn('abonemen'));
    }
};
