<?php

namespace Tests\Unit;

use App\Models\KnowledgeBase;
use App\Services\KnowledgeBaseSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KnowledgeBaseSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_it_builds_active_snapshot_for_fastapi(): void
    {
        KnowledgeBase::withoutEvents(function (): void {
            KnowledgeBase::query()->create([
                'question' => 'Berapa harga laundry kiloan?',
                'answer' => 'Mulai dari Rp 8.000 per kg.',
                'category' => 'harga',
                'keywords' => ['harga', 'kiloan'],
                'is_active' => true,
            ]);

            KnowledgeBase::query()->create([
                'question' => 'Data nonaktif',
                'answer' => 'Tidak boleh ikut sync.',
                'category' => 'lainnya',
                'keywords' => ['nonaktif'],
                'is_active' => false,
            ]);
        });

        $snapshot = app(KnowledgeBaseSyncService::class)->buildActiveSnapshot();

        $this->assertCount(1, $snapshot);
        $this->assertSame('Berapa harga laundry kiloan?', $snapshot[0]['question']);
        $this->assertSame('Mulai dari Rp 8.000 per kg.', $snapshot[0]['answer']);
        $this->assertSame('harga', $snapshot[0]['category']);
        $this->assertSame(['harga', 'kiloan'], $snapshot[0]['keywords']);
        $this->assertTrue($snapshot[0]['is_active']);
    }

    public function test_it_syncs_active_snapshot_and_records_status(): void
    {
        config([
            'laundryaku.fastapi_sync_url' => 'http://fastapi.test/knowledge-base/sync',
            'laundryaku.fastapi_stale_after_seconds' => 86400,
        ]);

        KnowledgeBase::withoutEvents(function (): void {
            KnowledgeBase::query()->create([
                'question' => 'Apakah ada promo?',
                'answer' => 'Promo mengikuti panel admin.',
                'category' => 'promo',
                'keywords' => ['promo', 'diskon'],
                'is_active' => true,
            ]);
        });

        Http::fake([
            'http://fastapi.test/knowledge-base/sync' => Http::response([
                'status' => 'success',
                'data_count' => 1,
                'last_sync_at' => 1778850947.0,
                'last_sync_source' => 'laravel_push',
                'is_stale' => false,
                'threshold' => 0.24,
            ]),
        ]);

        $service = app(KnowledgeBaseSyncService::class);
        $result = $service->syncActiveKnowledgeBase();

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['count']);
        $this->assertSame(1, $result['remote_count']);
        $this->assertFalse($result['is_stale']);
        $this->assertNotNull($result['synced_at']);

        Http::assertSent(function (Request $request): bool {
            $payload = $request->data();

            return $request->url() === 'http://fastapi.test/knowledge-base/sync'
                && $payload['data'][0]['question'] === 'Apakah ada promo?'
                && $payload['data'][0]['keywords'] === ['promo', 'diskon'];
        });

        $lastSync = $service->getLastSyncStatus();

        $this->assertTrue($lastSync['success']);
        $this->assertSame(1, $lastSync['count']);
        $this->assertSame('Knowledge base berhasil disinkronkan ke FastAPI.', $lastSync['message']);
    }
}
