<?php

namespace Tests\Feature;

use App\Filament\Resources\AdditionalFeeResource;
use App\Filament\Resources\KnowledgeBaseResource;
use App\Filament\Resources\OutletSettingResource;
use App\Filament\Resources\PromoResource;
use App\Filament\Resources\ServiceResource;
use App\Filament\Widgets\ChatbotReadinessWidget;
use App\Models\KnowledgeBase;
use App\Models\Order;
use App\Models\Promo;
use App\Models\User;
use App\Services\DashboardInsightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_page_renders_successfully(): void
    {
        $user = User::factory()->owner()->create();

        $response = $this
            ->actingAs($user)
            ->get('/admin');

        $response
            ->assertOk()
            ->assertSee('Dasbor', false)
            ->assertSee('Ringkasan Hari Ini', false)
            ->assertSee('Fokus Operasional', false)
            ->assertSeeInOrder(['Fokus Operasional', 'Pantauan Mesin', 'Aksi Cepat'], false)
            ->assertDontSee('Perlu Ditindaklanjuti', false)
            ->assertDontSee('Tidak ada tindak lanjut operasional saat ini.', false)
            ->assertSee('Tambah FAQ chatbot', false)
            ->assertDontSee('Kesiapan KB chatbot', false)
            ->assertDontSee('Kesiapan Chatbot', false)
            ->assertDontSee('Ringkasan FAQ Chatbot', false)
            ->assertDontSee('Perlu dirapikan', false);

    }

    public function test_staff_dashboard_hides_owner_only_quick_actions(): void
    {
        $staff = User::factory()->staff()->create();

        Promo::query()->create([
            'name' => 'Promo owner',
            'is_active' => true,
            'end_date' => now()->addDay()->toDateString(),
        ]);

        $response = $this
            ->actingAs($staff)
            ->get('/admin');

        $response
            ->assertOk()
            ->assertSee('Tambah order laundry', false)
            ->assertSee('Buka data order', false)
            ->assertSee('Pantau mesin laundry', false)
            ->assertSeeInOrder(['Pantauan Mesin', 'Aksi Cepat'], false)
            ->assertDontSee('Perlu Ditindaklanjuti', false)
            ->assertDontSee('Tambah promo', false)
            ->assertDontSee('Tambah FAQ chatbot', false)
            ->assertDontSee('Kesiapan Chatbot', false)
            ->assertDontSee('promo berakhir dalam 3 hari', false)
            ->assertDontSee('Knowledge Base', false);

        foreach (app(DashboardInsightService::class)->getQuickActions() as $action) {
            $this->get($action['url'])->assertOk();
        }
    }

    public function test_dashboard_keeps_operational_summary_and_working_quick_actions(): void
    {
        $this->actingAs(User::factory()->owner()->create());

        Order::query()->create([
            'order_number' => 'ORD-READY',
            'customer_name' => 'Pelanggan Siap',
            'customer_phone' => '081234567890',
            'status' => 'ready',
        ]);
        Order::query()->create([
            'order_number' => 'ORD-WAITING',
            'customer_name' => 'Pelanggan Menunggu',
            'customer_phone' => '081234567891',
            'status' => 'pending',
            'priority_level' => 1,
        ]);
        Order::query()->create([
            'order_number' => 'ORD-VERIFY',
            'customer_name' => 'Pelanggan Validasi',
            'customer_phone' => '081234567892',
            'status' => 'pending_verification',
        ]);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('1 order prioritas masih menunggu', false)
            ->assertSee('Pending Validasi', false)
            ->assertSee('Siap Diambil', false)
            ->assertSee('Belum Lunas', false)
            ->assertSeeInOrder(['Fokus Operasional', 'Pantauan Mesin', 'Aksi Cepat'], false)
            ->assertSee('wire:poll.30s', false)
            ->assertDontSee('Perlu Ditindaklanjuti', false)
            ->assertDontSee('Tidak ada tindak lanjut operasional saat ini.', false)
            ->assertDontSee('promo berakhir dalam 3 hari', false);

        foreach (app(DashboardInsightService::class)->getQuickActions() as $action) {
            $this->get($action['url'])->assertOk();
        }
    }

    public function test_faq_summary_is_available_on_knowledge_base_page_without_quantity_warnings(): void
    {
        $this->actingAs(User::factory()->owner()->create());

        $activeFaq = KnowledgeBase::query()->create([
            'question' => 'Bagaimana mengajukan keluhan?',
            'answer' => 'Hubungi kasir dengan nomor order.',
            'category' => 'keluhan',
            'is_active' => true,
            'is_public' => true,
            'needs_review' => false,
        ]);
        $draftFaq = KnowledgeBase::query()->create([
            'question' => 'Apakah tersedia perawatan khusus?',
            'answer' => 'Konfirmasi jenis bahan kepada kasir.',
            'category' => 'perawatan',
            'needs_review' => true,
        ]);

        $this->get('/admin/knowledge-bases')
            ->assertOk()
            ->assertSee('Ringkasan FAQ Chatbot', false);

        Livewire::test(ChatbotReadinessWidget::class)
            ->assertSee('FAQ aktif', false)
            ->assertSee('FAQ draf', false)
            ->assertSee('1/10', false)
            ->assertSee('Satu jawaban yang lengkap dapat cukup untuk satu topik.', false)
            ->assertDontSee('Perlu dirapikan', false);

        $draftUrl = KnowledgeBaseResource::getUrl(parameters: ['tableFilters' => ['publication_status' => ['value' => 'draft']]], panel: 'admin');
        $this->get($draftUrl)
            ->assertOk()
            ->assertSee($draftFaq->question, false)
            ->assertDontSee($activeFaq->question, false);
    }

    public function test_staff_can_read_master_resources_and_cannot_access_owner_only_chatbot_tools(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff);

        $this->assertTrue(AdditionalFeeResource::canAccess());
        $this->assertFalse(KnowledgeBaseResource::canAccess());
        $this->assertTrue(OutletSettingResource::canAccess());
        $this->assertTrue(PromoResource::canAccess());
        $this->assertTrue(ServiceResource::canAccess());
    }

    public function test_owner_can_access_owner_only_resources(): void
    {
        $owner = User::factory()->owner()->create();

        $this->actingAs($owner);

        $this->assertTrue(AdditionalFeeResource::canAccess());
        $this->assertTrue(KnowledgeBaseResource::canAccess());
        $this->assertTrue(OutletSettingResource::canAccess());
        $this->assertTrue(PromoResource::canAccess());
        $this->assertTrue(ServiceResource::canAccess());
    }
}
