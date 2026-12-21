<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('water_bills', function (Blueprint $table) {
            $table->foreignId('customer_group_id')->nullable()->after('user_id')->constrained('tariff_categories')->restrictOnDelete();
            $table->decimal('abonemen', 12, 2)->default(0)->after('admin_fee');
        });
        DB::table('water_bills')->orderBy('id')->get()->each(function ($bill) {
            $history = DB::table('customer_group_histories')->where('user_id', $bill->user_id)->where('effective_period', '<=', $bill->billing_period.'-01')->orderByDesc('effective_period')->first();
            $groupId = $history?->new_group_id ?? DB::table('users')->where('id', $bill->user_id)->value('tariff_category_id');
            if ($groupId) {
                DB::table('water_bills')->where('id', $bill->id)->update(['customer_group_id' => $groupId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('water_bills', function (Blueprint $table) {
            $table->dropForeign(['customer_group_id']);
            $table->dropColumn(['customer_group_id', 'abonemen']);
        });
    }
};
