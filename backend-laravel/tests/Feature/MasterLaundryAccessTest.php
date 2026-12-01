<?php

namespace Tests\Feature;

use App\Filament\Resources\AdditionalFeeResource;
use App\Filament\Resources\AdditionalFeeResource\Pages\ListAdditionalFees;
use App\Filament\Resources\AdditionalFeeResource\Pages\ViewAdditionalFee;
use App\Filament\Resources\OutletSettingResource\Pages\ListOutletSettings;
use App\Filament\Resources\PromoResource;
use App\Filament\Resources\PromoResource\Pages\ListPromos;
use App\Filament\Resources\PromoResource\Pages\ViewPromo;
use App\Filament\Resources\ServiceResource;
use App\Filament\Resources\ServiceResource\Pages\ListServices;
use App\Filament\Resources\ServiceResource\Pages\ViewService;
use App\Models\AdditionalFee;
use App\Models\KnowledgeBase;
use App\Models\OutletSetting;
use App\Models\Promo;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterLaundryAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public static function masterTables(): array
    {
        return [
            'layanan' => [Service::class, ServiceResource::class, ListServices::class, ViewService::class, 'services', [
                'name' => 'Layanan uji', 'category' => 'Reguler', 'price_per_kg' => 8000, 'price_per_item' => 0,
            ]],
            'biaya' => [AdditionalFee::class, AdditionalFeeResource::class, ListAdditionalFees::class, ViewAdditionalFee::class, 'additional-fees', [
                'name' => 'Biaya uji', 'fee_type' => 'fixed', 'amount' => 5000,
            ]],
            'promo' => [Promo::class, PromoResource::class, ListPromos::class, ViewPromo::class, 'promos', [
                'name' => 'Promo uji', 'discount_percent' => 10, 'min_order_weight' => 0, 'min_order_items' => 0,
            ]],
        ];
    }

    #[DataProvider('masterTables')]
    public function test_staff_can_open_rows_but_cannot_write_through_routes_or_livewire(
        string $model, string $resource, string $listPage, string $viewPage, string $slug, array $attributes,
    ): void {
        $staff = User::factory()->staff()->create();
        $this->actingAs($staff);
        $record = $model::create([...$attributes, 'is_active' => true]);

        $this->assertTrue($staff->can('viewAny', $model));
        $this->assertTrue($staff->can('view', $record));
        foreach (['create', 'deleteAny'] as $ability) {
            $this->assertFalse($staff->can($ability, $model));
        }
        foreach (['update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse($staff->can($ability, $record));
        }

        $this->get('/admin/'.$slug)->assertOk();
        $this->get('/admin/'.$slug.'/'.$record->id)->assertOk();
        $this->get('/admin/'.$slug.'/create')->assertForbidden();
        $this->get('/admin/'.$slug.'/'.$record->id.'/edit')->assertForbidden();

        $page = Livewire::test($listPage)
            ->assertActionHidden('create')
            ->assertTableBulkActionHidden('delete')
            ->assertCanSeeTableRecords([$record]);

        $this->assertSame($resource::getUrl('view', ['record' => $record]), $page->instance()->getTable()->getRecordUrl($record));

        // A forged inline update and bulk-delete request must leave the database untouched.
        $page->call('updateTableColumnState', 'is_active', (string) $record->id, false);
        $this->assertTrue($record->fresh()->is_active);
        $page->call('mountTableBulkAction', 'delete', [(string) $record->id])
            ->call('callMountedTableBulkAction');
        $this->assertNotNull($record->fresh());

        Livewire::test($viewPage, ['record' => $record->id])
            ->assertFormFieldIsDisabled('name')
            ->assertFormFieldIsDisabled('is_active')
            ->assertDontSee('Simpan perubahan');
    }

    #[DataProvider('masterTables')]
    public function test_owner_retains_edit_links_inline_updates_and_precise_timestamps(
        string $model, string $resource, string $listPage, string $viewPage, string $slug, array $attributes,
    ): void {
        $this->actingAs(User::factory()->owner()->create());
        $this->travelTo(CarbonImmutable::parse('2026-10-07 20:14:00', 'Asia/Jakarta'));
        $record = $model::create([...$attributes, 'is_active' => true]);

        $page = Livewire::test($listPage)
            ->assertActionVisible('create')
            ->assertTableBulkActionVisible('delete')
            ->assertSee('07/10/2026 20:14');
        $this->assertSame($resource::getUrl('edit', ['record' => $record]), $page->instance()->getTable()->getRecordUrl($record));
        $this->get('/admin/'.$slug.'/'.$record->id.'/edit')->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-10-07 20:16:00', 'Asia/Jakarta'));
        $page->call('updateTableColumnState', 'is_active', (string) $record->id, false)->assertSee('07/10/2026 20:16');
        $this->assertFalse($record->fresh()->is_active);
    }

    public function test_staff_sees_all_master_navigation_but_not_owner_only_chatbot_tools(): void
    {
        OutletSetting::current();
        $this->actingAs(User::factory()->staff()->create());
        $this->get('/admin/outlet-settings')->assertOk()
            ->assertSee('Layanan &amp; Harga', false)
            ->assertSee('Biaya Tambahan')
            ->assertSee('Promo')
            ->assertSee('Pengaturan Outlet')
            ->assertSee('Hanya baca')
            ->assertDontSee('Simpan perubahan');
        $this->assertFalse(auth()->user()->can('viewAny', KnowledgeBase::class));
        $this->get('/admin/knowledge-bases')->assertForbidden();
    }

    public function test_staff_does_not_bootstrap_missing_outlet_data(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->get('/admin/outlet-settings')->assertNotFound();
        $this->assertDatabaseCount('outlet_settings', 0);
    }

    public function test_outlet_policy_blocks_every_staff_write_ability(): void
    {
        $outlet = OutletSetting::current();
        $staff = User::factory()->staff()->create();
        foreach (['create', 'deleteAny'] as $ability) {
            $this->assertFalse($staff->can($ability, OutletSetting::class));
        }
        foreach (['update', 'delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertFalse($staff->can($ability, $outlet));
        }

        $this->actingAs($staff);
        $page = Livewire::test(ListOutletSettings::class)->assertOk();
        foreach (['business_name', 'operational_status', 'payment_methods', 'weekly_hours.monday.opens_at', 'special_hours'] as $field) {
            $page->assertFormFieldIsDisabled($field);
        }
        $original = $outlet->fresh()->getAttributes();
        $page->set('data.operational_status', 'closed')->call('save')->assertForbidden();
        $this->assertSame($original, $outlet->fresh()->getAttributes());
    }
}
