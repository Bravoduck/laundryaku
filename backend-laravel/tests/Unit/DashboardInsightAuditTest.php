<?php

namespace Tests\Unit;

use App\Models\KnowledgeBase;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\Promo;
use App\Models\User;
use App\Services\DashboardInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardInsightAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 10, 7)->setTime(12, 0));
        $this->actingAs(User::factory()->owner()->create());
    }

    public function test_empty_database_produces_zero_snapshots_and_no_attention_items(): void
    {
        $insights = app(DashboardInsightService::class);

        foreach ($insights->getBusinessSnapshot() as $value) {
            $this->assertEquals(0, $value);
        }
        foreach ($insights->getOperationsSnapshot() as $value) {
            $this->assertSame(0, $value);
        }
        $this->assertSame([], $insights->getAttentionItems());
        $readiness = $insights->getChatbotReadiness();
        $this->assertSame(0, $readiness['active_entries']);
        $this->assertSame(10, count($readiness['missing_categories']));
    }

    public function test_daily_totals_include_midnight_boundaries_and_exclude_adjacent_days(): void
    {
        foreach (['2026-10-06 23:59:59', '2026-10-07 00:00:00', '2026-10-07 23:59:59', '2026-10-08 00:00:00'] as $index => $date) {
            $order = Order::query()->create([
                'order_number' => 'ORD-DAY-'.$index,
                'customer_name' => 'Penguji',
                'customer_phone' => '081234567890',
                'total_amount' => 12500,
                'status' => 'completed',
                'completed_at' => $date,
            ]);
            $order->created_at = $date;
            $order->save();
        }

        $snapshot = app(DashboardInsightService::class)->getBusinessSnapshot();
        $this->assertSame(2, $snapshot['orders_today']);
        $this->assertSame(25000.0, $snapshot['orders_today_value']);
        $this->assertSame(2, $snapshot['completed_today']);
        $this->assertSame(0, $snapshot['active_orders']);
    }

    public function test_overdue_count_uses_active_assignment_then_machine_fallback(): void
    {
        $order = Order::query()->create([
            'order_number' => 'ORD-MACHINE-AUDIT',
            'customer_name' => 'Penguji',
            'customer_phone' => '081234567890',
            'status' => 'washing',
        ]);

        $scenarios = [
            ['status' => 'washing', 'machine_minutes' => 10, 'assignment_minutes' => -10, 'overdue' => true],
            ['status' => 'drying', 'machine_minutes' => -10, 'assignment_minutes' => 10, 'overdue' => false],
            ['status' => 'washing', 'machine_minutes' => -10, 'assignment_minutes' => null, 'overdue' => true],
            ['status' => 'washing', 'machine_minutes' => -10, 'overdue' => true],
            ['status' => 'available', 'machine_minutes' => -10, 'overdue' => false],
            ['status' => 'washing', 'machine_minutes' => -10, 'is_active' => false, 'overdue' => false],
        ];

        foreach ($scenarios as $index => $scenario) {
            $machine = Machine::query()->create([
                'name' => 'Mesin audit '.$index,
                'type' => $scenario['status'] === 'drying' ? 'pengering' : 'cuci',
                'capacity_kg' => 10,
                'status' => $scenario['status'],
                'estimated_finish_time' => now()->addMinutes($scenario['machine_minutes']),
                'is_active' => $scenario['is_active'] ?? true,
            ]);
            if (array_key_exists('assignment_minutes', $scenario)) {
                OrderMachineAssignment::query()->create([
                    'order_id' => $order->id,
                    'machine_id' => $machine->id,
                    'process_type' => $scenario['status'],
                    'status' => OrderMachineAssignment::STATUS_ACTIVE,
                    'started_at' => now()->subHour(),
                    'estimated_finish_at' => $scenario['assignment_minutes'] === null ? null : now()->addMinutes($scenario['assignment_minutes']),
                ]);
            }
        }

        $snapshot = app(DashboardInsightService::class)->getBusinessSnapshot();
        $this->assertSame(3, $snapshot['overdue_machines']);
        $this->assertSame(1, $snapshot['available_machines']);
    }

    public function test_chatbot_coverage_excludes_inactive_private_and_unreviewed_faqs(): void
    {
        foreach ([
            ['category' => 'harga', 'is_active' => true, 'is_public' => true, 'needs_review' => false],
            ['category' => 'harga', 'is_active' => true, 'is_public' => true, 'needs_review' => false],
            ['category' => 'promo', 'is_active' => false, 'is_public' => true, 'needs_review' => false],
            ['category' => 'layanan', 'is_active' => true, 'is_public' => false, 'needs_review' => false],
            ['category' => 'lokasi', 'is_active' => true, 'is_public' => true, 'needs_review' => true],
        ] as $index => $attributes) {
            KnowledgeBase::query()->create(array_merge([
                'question' => 'Pertanyaan audit '.$index,
                'answer' => 'Jawaban audit.',
            ], $attributes));
        }

        $readiness = app(DashboardInsightService::class)->getChatbotReadiness();
        $this->assertSame(2, $readiness['active_entries']);
        $this->assertSame(1, $readiness['pending_review_entries']);
        $this->assertSame(['harga'], $readiness['covered_categories']);
        $this->assertSame([], $readiness['thin_categories']);
        $this->assertContains('promo', $readiness['missing_categories']);
        $this->assertContains('layanan', $readiness['missing_categories']);
        $this->assertContains('lokasi', $readiness['missing_categories']);
    }

    public function test_cached_attention_items_keep_owner_promos_separate_from_staff(): void
    {
        Promo::query()->create([
            'name' => 'Promo audit',
            'is_active' => true,
            'end_date' => now()->addDays(2)->toDateString(),
        ]);

        // Exercise the cache path used outside tests, with the test array cache.
        $this->app->instance('env', 'local');
        $insights = app(DashboardInsightService::class);
        $ownerItems = $insights->getAttentionItems();
        $this->assertCount(1, $ownerItems);
        $this->assertSame('promo berakhir dalam 3 hari', $ownerItems[0]['label']);

        $this->actingAs(User::factory()->staff()->create());
        $this->assertSame([], $insights->getAttentionItems());
        $this->assertCount(3, $insights->getQuickActions());

        $this->actingAs(User::factory()->owner()->create());
        $this->assertSame($ownerItems, $insights->getAttentionItems());
        $this->assertCount(5, $insights->getQuickActions());
    }
}
