<?php

use App\Services\OutletOperatingHours;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outlet_settings', function (Blueprint $table) {
            $table->json('weekly_hours')->nullable();
            $table->json('special_hours')->nullable();
            $table->string('operational_status')->default('open');
        });
        DB::table('outlet_settings')->orderBy('id')->each(function ($outlet): void {
            DB::table('outlet_settings')->where('id', $outlet->id)->update([
                'weekly_hours' => json_encode(OutletOperatingHours::legacySchedule($outlet->weekday_hours, $outlet->weekend_hours)),
            ]);
        });
        Cache::forget('laundryaku.outlet_setting.current');
    }

    public function down(): void
    {
        Schema::table('outlet_settings', fn (Blueprint $table) => $table->dropColumn(['weekly_hours', 'special_hours', 'operational_status']));
        Cache::forget('laundryaku.outlet_setting.current');
    }
};
