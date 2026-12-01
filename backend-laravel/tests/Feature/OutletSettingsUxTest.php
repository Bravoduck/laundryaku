<?php

namespace Tests\Feature;

use App\Filament\Resources\OutletSettingResource\Pages\ListOutletSettings;
use App\Models\OutletSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OutletSettingsUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->owner()->create());
        $this->travelTo(CarbonImmutable::parse('2026-10-07 20:14:00', 'Asia/Jakarta'));
    }

    public function test_menu_opens_single_outlet_form_directly_and_initializes_only_one_record(): void
    {
        $this->get('/admin/outlet-settings')->assertOk()
            ->assertSee('Identitas Outlet Laundry')
            ->assertSee('07/10/2026 20:14')
            ->assertDontSee('fi-ta-table', false);
        $this->get('/admin/outlet-settings')->assertOk();
        $this->assertDatabaseCount('outlet_settings', 1);
    }

    public function test_save_stays_on_page_updates_timestamp_and_reloads_saved_form_state(): void
    {
        $outlet = OutletSetting::current();
        $this->travelTo(CarbonImmutable::parse('2026-10-07 20:17:00', 'Asia/Jakarta'));
        Livewire::test(ListOutletSettings::class)
            ->fillForm(['business_name' => 'Laundry Baru'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNoRedirect()
            ->assertSee('07/10/2026 20:17')
            ->assertFormSet(['business_name' => 'Laundry Baru'])
            ->assertNotified('Pengaturan outlet tersimpan');
        $this->assertSame('Laundry Baru', OutletSetting::current()->business_name);
        $this->assertSame('20:17', $outlet->fresh()->updated_at->format('H:i'));
    }

    public function test_save_without_changes_preserves_last_modified_time(): void
    {
        $outlet = OutletSetting::current();
        $original = $outlet->updated_at->toDateTimeString();
        $this->travelTo(CarbonImmutable::parse('2026-10-07 20:18:00', 'Asia/Jakarta'));
        Livewire::test(ListOutletSettings::class)->call('save')
            ->assertNotNotified('Pengaturan outlet tersimpan')
            ->assertNotNotified('Belum ada perubahan untuk disimpan');
        $this->assertSame($original, $outlet->fresh()->updated_at->toDateTimeString());
    }

    public function test_reverted_changes_do_not_write_or_show_a_saved_notification(): void
    {
        $outlet = OutletSetting::current();
        $original = $outlet->fresh()->getAttributes();

        Livewire::test(ListOutletSettings::class)
            ->fillForm(['tagline' => 'Perubahan sementara'])
            ->fillForm(['tagline' => $outlet->tagline])
            ->call('save')
            ->assertNotNotified('Pengaturan outlet tersimpan');

        $this->assertSame($original, $outlet->fresh()->getAttributes());
    }

    public function test_equivalent_numeric_value_does_not_show_a_saved_notification(): void
    {
        $outlet = OutletSetting::current();
        $original = $outlet->fresh()->getAttributes();

        Livewire::test(ListOutletSettings::class)
            ->fillForm(['pickup_radius_km' => (string) $outlet->pickup_radius_km])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified('Pengaturan outlet tersimpan');

        $this->assertSame($original, $outlet->fresh()->getAttributes());
    }

    public function test_equivalent_picker_time_does_not_write_or_show_a_saved_notification(): void
    {
        $outlet = OutletSetting::current();
        $original = $outlet->fresh()->getAttributes();

        Livewire::test(ListOutletSettings::class)
            ->fillForm(['weekly_hours.monday.opens_at' => '2026-10-07 08:00:00'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified('Pengaturan outlet tersimpan');

        $this->assertSame($original, $outlet->fresh()->getAttributes());
    }

    public function test_backslash_changes_are_detected_and_saved(): void
    {
        $outlet = OutletSetting::current();
        $changed = $outlet->tagline.chr(92);

        Livewire::test(ListOutletSettings::class)
            ->fillForm(['tagline' => $changed])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Pengaturan outlet tersimpan');

        $this->assertSame($changed, $outlet->fresh()->tagline);
    }

    public function test_discard_restores_latest_data_and_clears_validation_errors_without_writing(): void
    {
        $outlet = OutletSetting::current();
        $original = $outlet->fresh()->getAttributes();
        Livewire::test(ListOutletSettings::class)
            ->fillForm(['business_name' => '', 'weekly_hours.monday.closes_at' => '07:00'])
            ->call('save')->assertHasFormErrors(['business_name', 'weekly_hours.monday.closes_at'])
            ->callAction('discard')
            ->assertHasNoFormErrors()
            ->assertFormSet(['business_name' => $outlet->business_name]);
        $this->assertSame($original, $outlet->fresh()->getAttributes());
    }

    public function test_stale_session_cannot_overwrite_changes_even_with_same_second_timestamp(): void
    {
        $outlet = OutletSetting::current();
        $first = Livewire::test(ListOutletSettings::class);
        $stale = Livewire::test(ListOutletSettings::class);

        $first->fillForm(['business_name' => 'Perubahan sesi pertama'])->call('save')->assertHasNoFormErrors();
        $stale->fillForm(['business_name' => 'Perubahan lama'])->call('save')
            ->assertNotified('Pengaturan sudah berubah')
            ->assertFormSet(['business_name' => 'Perubahan lama']);
        $this->assertSame('Perubahan sesi pertama', $outlet->fresh()->business_name);

        $stale->callAction('discard')->assertFormSet(['business_name' => 'Perubahan sesi pertama']);
        $stale->fillForm(['tagline' => 'Perubahan setelah memuat ulang'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Perubahan setelah memuat ulang', $outlet->fresh()->tagline);
    }
}
