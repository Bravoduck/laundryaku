<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\DashboardInsightService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardCommitCacheTest extends TestCase
{
    use DatabaseMigrations;

    public function test_commit_discards_snapshots_repopulated_while_order_was_being_saved(): void
    {
        $this->app->instance('env', 'local');
        $order = Order::query()->create([
            'order_number' => 'ORD-COMMIT-CACHE',
            'customer_name' => 'Penguji commit',
            'customer_phone' => '081234567890',
            'status' => 'pending',
            'total_amount' => 12000,
        ]);
        $insights = app(DashboardInsightService::class);
        $before = $insights->getBusinessSnapshot();
        $oldOperations = $insights->getOperationsSnapshot();

        DB::transaction(function () use ($order, $before, $oldOperations): void {
            $order->update(['status' => 'ready', 'total_amount' => 24000]);
            // Simulate a different request caching the old committed data.
            Cache::put('dashboard.business_snapshot.'.now()->toDateString(), $before, 15);
            Cache::put('dashboard.operations_snapshot', $oldOperations, 15);
        });

        $this->assertSame(24000.0, $insights->getBusinessSnapshot()['orders_today_value']);
        $this->assertSame(0, $insights->getOperationsSnapshot()['waiting']);
        $this->assertSame(1, $insights->getOperationsSnapshot()['ready']);
    }
}
