<?php

namespace Tests\Feature;

use App\Filament\Resources\KnowledgeBaseResource\Pages\CreateKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\EditKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\ListKnowledgeBases;
use App\Models\KnowledgeBase;
use App\Models\Service;
use App\Models\User;
use App\Services\CustomerAnswerService;
use App\Services\KnowledgeBaseSyncService;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeBaseNominalUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
    }

    private function fields(array $extra = []): array
    {
        return array_merge([
            'question' => 'Berapa harga setrika saja?', 'category' => 'harga',
            'is_active' => true, 'is_public' => true, 'needs_review' => false,
        ], $extra);
    }

    public function test_monetary_sources_can_be_created_without_manual_answer(): void
    {
        foreach (array_keys(KnowledgeBaseNominal::SOURCES) as $source) {
            Livewire::test(CreateKnowledgeBase::class)
                ->fillForm($this->fields(['response_key' => $source]))
                ->call('create')->assertHasNoFormErrors();

            $row = KnowledgeBase::query()->latest('id')->firstOrFail();
            $this->assertSame(KnowledgeBaseNominal::routingText($source), $row->answer);
            $this->assertFalse(KnowledgeBaseNominal::containsAmount($row->answer));
        }
    }

    public function test_edit_and_sync_discard_stale_or_injected_dynamic_amounts(): void
    {
        $row = KnowledgeBase::create($this->fields(['response_key' => 'prices']));
        // Simulate a pre-existing record written before the UX change.
        DB::table('knowledge_bases')->where('id', $row->id)->update(['answer' => 'Harga lama Rp 8.000/kg.']);
        $this->assertSame(KnowledgeBaseNominal::routingText('prices'), app(KnowledgeBaseSyncService::class)->buildActiveSnapshot()[0]['answer']);

        Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])
            ->fillForm(['answer' => 'Harga disisipkan Rp 999.000/kg.', 'aliases' => ['tarif setrika']])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(KnowledgeBaseNominal::routingText('prices'), $row->fresh()->answer);
        $this->assertSame(['tarif setrika'], $row->fresh()->aliases);
    }

    public function test_manual_nominals_are_rejected_but_policy_quantities_are_allowed(): void
    {
        foreach (['Rp 8.000/kg', 'IDR 8000', 'Biaya 8000', 'Tarif 8 ribu', '8000/kg', 'Diskon 10%', 'Diskon 10 persen'] as $amount) {
            Livewire::test(CreateKnowledgeBase::class)
                ->fillForm($this->fields(['answer' => $amount]))
                ->call('create')->assertHasFormErrors(['answer']);
        }
        $this->assertSame(0, KnowledgeBase::count());

        Livewire::test(CreateKnowledgeBase::class)
            ->fillForm($this->fields(['question' => 'Berapa minimum berat?', 'answer' => 'Ketentuan 3 kg dan estimasi 24 jam perlu dikonfirmasi ke kasir.']))
            ->call('create')->assertHasNoFormErrors();
    }

    public function test_switching_to_manual_text_requires_an_explicit_new_answer(): void
    {
        $row = KnowledgeBase::create($this->fields(['response_key' => 'prices']));
        Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])
            ->set('data.response_key', null)
            ->call('save')->assertHasFormErrors(['answer' => 'required']);
        $this->assertSame('prices', $row->fresh()->response_key);
    }

    public function test_list_shows_all_faqs_and_status_filter_preserves_unpublished_archive(): void
    {
        $customer = KnowledgeBase::create($this->fields(['response_key' => 'prices']));
        $archive = KnowledgeBase::create($this->fields(['question' => 'Harga lama?', 'answer' => 'Rp 8.000/kg', 'is_public' => false, 'needs_review' => true]));
        Livewire::test(ListKnowledgeBases::class)
            ->assertCanSeeTableRecords([$customer, $archive])
            ->assertSee('Nominal tidak disimpan di FAQ.')
            ->filterTable('publication_status', 'draft')
            ->assertCanSeeTableRecords([$archive])->assertCanNotSeeTableRecords([$customer])
            ->assertSee('Draf belum ditinjau.')->assertDontSee('Rp 8.000/kg')
            ->resetTableFilters()->assertCanSeeTableRecords([$customer, $archive]);
        $this->assertSame('Rp 8.000/kg', $archive->fresh()->answer);
        $this->assertFalse($archive->fresh()->is_public);
    }

    public function test_preview_reads_latest_master_and_never_saves_its_amount(): void
    {
        $row = KnowledgeBase::create($this->fields(['response_key' => 'prices']));
        $service = Service::create(['name' => 'Setrika Saja', 'price_per_kg' => 6000, 'is_active' => true]);
        Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])->assertSee('Rp 6.000/kg');
        $service->update(['price_per_kg' => 7500]);
        Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])
            ->assertSee('Rp 7.500/kg')->assertDontSee('Rp 6.000/kg');
        $this->assertSame(KnowledgeBaseNominal::routingText('prices'), $row->fresh()->answer);
    }

    public function test_missing_master_and_legacy_manual_price_do_not_restore_old_amounts(): void
    {
        $answers = app(CustomerAnswerService::class);
        $this->assertStringNotContainsString('8.000', $answers->resolve('prices', '', 'Rp 8.000/kg'));
        $this->assertSame('Informasi ini perlu dikonfirmasi ke kasir.', $answers->resolve(null, '', 'Rp 8.000/kg'));
        $this->assertSame('Konfirmasi minimum berat ke kasir.', $answers->resolve(null, '', 'Konfirmasi minimum berat ke kasir.'));
    }
}
