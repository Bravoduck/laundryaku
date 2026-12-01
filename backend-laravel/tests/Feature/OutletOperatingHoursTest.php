<?php

namespace Tests\Feature;

use App\Filament\Resources\OutletSettingResource\Pages\EditOutletSetting;
use App\Filament\Resources\OutletSettingResource\Pages\ListOutletSettings;
use App\Models\KnowledgeBase;
use App\Models\OutletSetting;
use App\Models\User;
use App\Services\CosineSimilarityService;
use App\Services\CustomerAnswerService;
use App\Services\LaundryChatbotService;
use App\Services\OutletOperatingHours;
use Carbon\CarbonImmutable;
use Database\Seeders\CustomerKnowledgeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class OutletOperatingHoursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 10:00', 'Asia/Jakarta'));
    }

    private function outlet(array $data = []): OutletSetting
    {
        return OutletSetting::create(array_merge([
            'business_name' => 'Laundry Uji', 'phone_number' => '08123456789', 'address' => 'Jalan Uji',
            'payment_methods' => ['Cash'], 'operational_status' => 'open',
            'weekly_hours' => OutletOperatingHours::legacySchedule('08.00 - 20.00', '09.00 - 17.00'),
        ], $data));
    }

    public function test_legacy_hours_remain_available_and_are_backfilled_without_changing_them(): void
    {
        $migration = require database_path('migrations/2026_10_03_140000_add_daily_outlet_operating_hours.php');
        $migration->down();
        $outlet = OutletSetting::create(['business_name' => 'Lama', 'weekday_hours' => '07.30 - 21.15', 'weekend_hours' => '10:00 - 16:30']);
        $this->assertSame('07:30 - 21:15', app(OutletOperatingHours::class)->hoursText(app(OutletOperatingHours::class)->weeklySchedule($outlet)['monday']));
        $migration->up();
        $outlet->refresh();
        $this->assertSame('07:30', $outlet->weekly_hours['friday']['opens_at']);
        $this->assertSame('16:30', $outlet->weekly_hours['sunday']['closes_at']);
        $this->assertSame('07.30 - 21.15', $outlet->weekday_hours);
        $this->assertSame('open', $outlet->operational_status);
    }

    public function test_current_status_uses_local_time_and_exact_opening_and_closing_boundaries(): void
    {
        $outlet = $this->outlet();
        $hours = app(OutletOperatingHours::class);
        foreach (['07:59' => 'closed', '08:00' => 'open', '19:59' => 'open', '20:00' => 'closed'] as $time => $state) {
            $this->assertSame($state, $hours->status($outlet, CarbonImmutable::parse('2026-10-05 '.$time, 'Asia/Jakarta'))['state']);
        }
        $this->assertSame('open', $hours->status($outlet, CarbonImmutable::parse('2026-10-05 01:00', 'UTC'))['state']);
    }

    public function test_holiday_and_special_dates_override_weekly_hours_only_on_their_date(): void
    {
        $outlet = $this->outlet();
        $weekly = $outlet->weekly_hours;
        $weekly['monday']['is_closed'] = true;
        $outlet->update(['weekly_hours' => $weekly, 'special_hours' => [
            ['date' => '2026-10-05', 'is_closed' => false, 'opens_at' => '11:00', 'closes_at' => '15:00'],
            ['date' => '2026-10-06', 'is_closed' => true],
        ]]);
        $hours = app(OutletOperatingHours::class);
        $this->assertSame('closed', $hours->status($outlet)['state']);
        $this->assertSame('open', $hours->status($outlet, CarbonImmutable::parse('2026-10-05 12:00', 'Asia/Jakarta'))['state']);
        $this->assertSame('holiday', $hours->status($outlet, CarbonImmutable::parse('2026-10-06 12:00', 'Asia/Jakarta'))['state']);
        $this->assertSame('open', $hours->status($outlet, CarbonImmutable::parse('2026-10-07 12:00', 'Asia/Jakarta'))['state']);
        $this->assertSame('holiday', $hours->status($outlet, CarbonImmutable::parse('2026-10-12 12:00', 'Asia/Jakarta'))['state']);
        $outlet->update(['operational_status' => 'closed']);
        $this->assertSame('holiday', $hours->status($outlet, CarbonImmutable::parse('2026-10-07 12:00', 'Asia/Jakarta'))['state']);
    }

    public function test_daily_form_saves_independent_hours_and_retains_closed_day_hours(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $outlet = $this->outlet();
        Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
            ->fillForm([
                'weekly_hours.monday.opens_at' => '10:00', 'weekly_hours.monday.closes_at' => '16:00',
                'weekly_hours.sunday.is_closed' => true,
                'special_hours' => [['date' => '2026-10-07', 'is_closed' => true, 'opens_at' => null, 'closes_at' => null]],
            ])
            ->call('save')->assertHasNoFormErrors();
        $saved = $outlet->fresh();
        $this->assertSame('10:00', $saved->weekly_hours['monday']['opens_at']);
        $this->assertSame('08:00', $saved->weekly_hours['tuesday']['opens_at']);
        $this->assertTrue($saved->weekly_hours['sunday']['is_closed']);
        $this->assertSame('09:00', $saved->weekly_hours['sunday']['opens_at']);
        $this->assertTrue($saved->special_hours[0]['is_closed']);
    }

    public function test_form_rejects_backwards_hours_missing_times_and_duplicate_dates(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $outlet = $this->outlet();
        foreach (['08:00', '07:59'] as $close) {
            Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
                ->fillForm(['weekly_hours.monday.closes_at' => $close])->call('save')
                ->assertHasFormErrors(['weekly_hours.monday.closes_at']);
        }
        Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
            ->fillForm(['weekly_hours.tuesday.opens_at' => null])->call('save')
            ->assertHasFormErrors(['weekly_hours.tuesday.opens_at' => 'required']);
        $page = Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
            ->fillForm(['special_hours' => [
                ['date' => '2026-10-07', 'is_closed' => true], ['date' => '2026-10-07', 'is_closed' => true],
            ]])->call('save');
        $this->assertTrue($page->instance()->getErrorBag()->isNotEmpty());
        $this->assertNull($outlet->fresh()->special_hours);
    }

    public function test_custom_picker_saves_24_hour_times_and_compares_times_without_its_internal_date(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $outlet = $this->outlet();
        Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
            ->fillForm([
                'weekly_hours.monday.opens_at' => '2026-10-06 13:05:00',
                'weekly_hours.monday.closes_at' => '2026-10-05 23:45:00',
                'special_hours' => [[
                    'date' => '2026-10-07', 'is_closed' => false,
                    'opens_at' => '2026-10-05 00:15:00', 'closes_at' => '2026-10-05 22:30:00',
                ]],
            ])->call('save')->assertHasNoFormErrors();
        $saved = $outlet->fresh();
        $this->assertSame('13:05', $saved->weekly_hours['monday']['opens_at']);
        $this->assertSame('23:45', $saved->weekly_hours['monday']['closes_at']);
        $this->assertSame('00:15', $saved->special_hours[0]['opens_at']);
        $this->assertSame('22:30', $saved->special_hours[0]['closes_at']);

        foreach (['2026-10-07 12:59:00', '2026-10-05 24:00:00', '01:05 PM'] as $invalidClose) {
            Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])
                ->fillForm(['weekly_hours.monday.closes_at' => $invalidClose])->call('save')
                ->assertHasFormErrors(['weekly_hours.monday.closes_at']);
        }
        $this->assertSame('23:45', $outlet->fresh()->weekly_hours['monday']['closes_at']);
    }

    public function test_direct_settings_form_updates_cached_chatbot_status_without_changing_schedule(): void
    {
        $this->actingAs(User::factory()->owner()->create());
        $outlet = $this->outlet();
        $schedule = $outlet->weekly_hours;
        $this->assertSame('open', app(OutletOperatingHours::class)->status(OutletSetting::current())['state']);
        Livewire::test(ListOutletSettings::class)
            ->fillForm(['operational_status' => 'closed'])
            ->call('save')->assertHasNoFormErrors()->assertNoRedirect();
        $this->assertSame('holiday', app(OutletOperatingHours::class)->status(OutletSetting::current())['state']);
        $this->assertSame($schedule, $outlet->fresh()->weekly_hours);
        Livewire::test(ListOutletSettings::class)
            ->fillForm(['operational_status' => 'open'])
            ->call('save')->assertHasNoFormErrors()->assertNoRedirect();
        $this->assertSame('open', app(OutletOperatingHours::class)->status(OutletSetting::current())['state']);
    }

    public function test_staff_cannot_change_outlet_settings(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $outlet = $this->outlet();
        Livewire::test(ListOutletSettings::class)
            ->assertOk()
            ->assertFormFieldIsDisabled('business_name')
            ->fillForm(['business_name' => 'Perubahan tidak diizinkan'])
            ->call('save')->assertForbidden();
        $this->assertSame('Laundry Uji', $outlet->fresh()->business_name);
        Livewire::test(EditOutletSetting::class, ['record' => $outlet->id])->assertForbidden();
    }

    public function test_chatbot_reads_latest_daily_hours_dates_and_manual_holiday_without_resync(): void
    {
        $outlet = $this->outlet(['special_hours' => [['date' => '2026-10-06', 'is_closed' => true]]]);
        $faq = KnowledgeBase::create(['question' => 'Jam buka?', 'answer' => 'Jam lama.', 'category' => 'lokasi', 'response_key' => 'hours', 'is_active' => true, 'is_public' => true]);
        $mock = Mockery::mock(CosineSimilarityService::class);
        $mock->shouldReceive('getBestAnswer')->times(4)->andReturn([
            'score' => 0.9, 'is_confident' => true, 'matched_id' => $faq->id,
            'matched_question' => $faq->question, 'category' => 'lokasi',
        ]);
        $this->app->instance(CosineSimilarityService::class, $mock);
        $bot = app(LaundryChatbotService::class);
        $this->assertStringContainsString('Senin (05-10-2026): 08:00 - 20:00', $bot->getReply('hari senin buka jam berapa')['answer']);
        $weekly = $outlet->weekly_hours;
        $weekly['monday']['closes_at'] = '14:30';
        $outlet->update(['weekly_hours' => $weekly]);
        $this->assertStringContainsString('14:30', $bot->getReply('hari ini tutup jam berapa')['answer']);
        $this->assertStringContainsString('Selasa (06-10-2026): Libur / Tutup', $bot->getReply('apakah tanggal 2026-10-06 buka')['answer']);
        $outlet->update(['operational_status' => 'closed']);
        $answer = $bot->getReply('besok buka jam berapa')['answer'];
        $this->assertStringContainsString('Laundry Uji sedang libur/tutup', $answer);
        $this->assertStringContainsString('Selasa (06-10-2026): Libur / Tutup sementara', $answer);
    }

    public function test_professional_knowledge_template_is_editable_and_not_shown_as_holiday_when_open(): void
    {
        $outlet = $this->outlet();
        $this->seed(CustomerKnowledgeSeeder::class);
        $faq = KnowledgeBase::customerVisible()->where('canonical_key', 'outlet-status')->sole();
        $this->assertSame('outlet_status', $faq->response_key);
        $this->assertStringContainsString('Terima kasih atas pengertian Anda', $faq->answer);
        $answer = app(CustomerAnswerService::class)->resolve('outlet_status', 'hari ini buka', '');
        $this->assertStringContainsString('sedang buka', $answer);
        $this->assertStringNotContainsString('sedang libur', $answer);
        $faq->update(['answer' => 'Mohon maaf, {nama_outlet} sedang libur. Terima kasih atas pengertian Anda.']);
        $outlet->update(['operational_status' => 'closed']);
        $this->assertStringContainsString('Mohon maaf, Laundry Uji sedang libur.', app(CustomerAnswerService::class)->resolve('hours', '', ''));
        $this->seed(CustomerKnowledgeSeeder::class);
        $this->assertSame('Mohon maaf, {nama_outlet} sedang libur. Terima kasih atas pengertian Anda.', $faq->fresh()->answer);
    }

    public function test_other_answers_include_holiday_notice_but_after_hours_is_not_called_holiday(): void
    {
        $outlet = $this->outlet(['operational_status' => 'closed']);
        $bot = app(LaundryChatbotService::class);
        $reply = $bot->getReply('halo');
        $this->assertStringContainsString('sedang libur/tutup', $reply['answer']);
        $this->assertSame(1, substr_count($reply['answer'], 'sedang libur/tutup'));
        $outlet->update(['operational_status' => 'open']);
        $this->travelTo(CarbonImmutable::parse('2026-10-05 22:00', 'Asia/Jakarta'));
        $answer = app(CustomerAnswerService::class)->resolve('hours', 'hari ini buka', '');
        $this->assertStringContainsString('di luar jam operasional', $answer);
        $this->assertStringNotContainsString('sedang libur', $answer);
        $this->assertStringNotContainsString('sedang libur', $bot->getReply('halo')['answer']);
    }

    public function test_holiday_notice_still_appears_when_similarity_service_is_unavailable(): void
    {
        $this->outlet(['operational_status' => 'closed']);
        $mock = Mockery::mock(CosineSimilarityService::class);
        $mock->shouldReceive('getBestAnswer')->once()->andReturn(['available' => false, 'score' => 0]);
        $this->app->instance(CosineSimilarityService::class, $mock);
        $response = app(LaundryChatbotService::class)->getReply('harga setrika');
        $this->assertSame('service_unavailable', $response['response_type']);
        $this->assertStringContainsString('Laundry Uji sedang libur/tutup', $response['answer']);
    }
}
