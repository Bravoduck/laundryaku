<?php

namespace Tests\Feature;

use App\Filament\Resources\KnowledgeBaseResource;
use App\Filament\Resources\KnowledgeBaseResource\Pages\ListKnowledgeBases;
use App\Models\KnowledgeBase;
use App\Models\User;
use App\Services\KnowledgeBaseSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class KnowledgeBaseBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
    }

    private function faq(string $question, bool $draft = false): KnowledgeBase
    {
        return KnowledgeBase::create([
            'question' => $question,
            'answer' => 'Silakan konfirmasi ke kasir.',
            'category' => 'layanan',
            'is_active' => true,
            'is_public' => ! $draft,
            'needs_review' => $draft,
        ]);
    }

    public function test_confirmation_and_cancel_do_not_delete_any_faq(): void
    {
        $rows = [$this->faq('FAQ pertama?'), $this->faq('FAQ kedua?')];

        Livewire::test(ListKnowledgeBases::class)
            ->mountTableBulkAction('delete', $rows)
            ->assertSee('Hapus 2 FAQ terpilih?')
            ->call('unmountTableBulkAction')
            ->assertSet('mountedTableBulkAction', null)
            ->assertCanSeeTableRecords($rows);

        $this->assertSame(2, KnowledgeBase::count());
    }

    public function test_only_selected_faqs_are_deleted_and_chatbot_cache_is_invalidated(): void
    {
        $selected = [$this->faq('FAQ aktif?'), $this->faq('FAQ draf?', true)];
        $retained = $this->faq('FAQ tetap?');
        $revision = Cache::get('laundryaku.knowledge_base.revision');
        Cache::put('dashboard.chatbot_readiness', ['total' => 3]);

        Livewire::test(ListKnowledgeBases::class)
            ->callTableBulkAction('delete', $selected)
            ->assertNotified('2 FAQ berhasil dihapus')
            ->assertSet('selectedTableRecords', [])
            ->assertDispatched('deselectAllTableRecords')
            ->assertCanSeeTableRecords([$retained]);

        foreach ($selected as $row) {
            $this->assertModelMissing($row);
        }
        $this->assertModelExists($retained);
        $this->assertNotSame($revision, Cache::get('laundryaku.knowledge_base.revision'));
        $this->assertFalse(Cache::has('dashboard.chatbot_readiness'));
        $this->assertSame([$retained->id], array_column(app(KnowledgeBaseSyncService::class)->buildActiveSnapshot(), 'id'));
    }

    public function test_bulk_delete_respects_current_search_and_filters_even_with_extra_ids(): void
    {
        $target = $this->faq('Dicari draf?', true);
        $otherStatus = $this->faq('Dicari aktif?');
        $otherQuestion = $this->faq('Pertanyaan lain?', true);

        Livewire::test(ListKnowledgeBases::class)
            ->searchTable('Dicari')
            ->filterTable('publication_status', 'draft')
            ->callTableBulkAction('delete', [$target, $otherStatus, $otherQuestion])
            ->assertNotified('1 FAQ berhasil dihapus');

        $this->assertModelMissing($target);
        $this->assertModelExists($otherStatus);
        $this->assertModelExists($otherQuestion);
    }

    public function test_selection_across_pages_is_deleted_and_pagination_returns_to_valid_page(): void
    {
        $rows = collect(range(1, 12))->map(fn (int $number) => $this->faq('FAQ '.$number.'?'));
        $selected = [$rows->first(), $rows->last()];

        $page = Livewire::test(ListKnowledgeBases::class)
            ->set('tableRecordsPerPage', 10)
            ->call('gotoPage', 2)
            ->callTableBulkAction('delete', $selected)
            ->assertNotified('2 FAQ berhasil dihapus')
            ->assertCanSeeTableRecords($rows->slice(1, 10));

        $this->assertSame(1, $page->instance()->getTablePage());
        $this->assertSame(10, KnowledgeBase::count());
    }

    public function test_select_all_keys_include_only_filtered_faqs_on_every_page(): void
    {
        $drafts = collect(range(1, 12))->map(fn (int $number) => $this->faq('Draf '.$number.'?', true));
        $this->faq('Aktif?');
        $page = Livewire::test(ListKnowledgeBases::class)
            ->set('tableRecordsPerPage', 10)
            ->filterTable('publication_status', 'draft');

        $this->assertEqualsCanonicalizing(
            $drafts->pluck('id')->all(),
            $page->instance()->getAllSelectableTableRecordKeys(),
        );
    }

    public function test_bulk_delete_rolls_back_all_records_if_one_delete_fails(): void
    {
        $first = $this->faq('Pertama?');
        $second = $this->faq('Kedua?');
        Event::listen('eloquent.deleting: '.KnowledgeBase::class, function (KnowledgeBase $record) use ($second): void {
            if ($record->is($second)) {
                throw new RuntimeException('Simulated delete failure');
            }
        });

        try {
            Livewire::test(ListKnowledgeBases::class)->callTableBulkAction('delete', [$first, $second]);
            $this->fail('Expected the delete failure to be propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated delete failure', $exception->getMessage());
        }

        $this->assertModelExists($first);
        $this->assertModelExists($second);
    }

    public function test_staff_cannot_access_or_bulk_delete_knowledge_base(): void
    {
        $row = $this->faq('FAQ tetap tersimpan?');
        $this->actingAs(User::factory()->staff()->create());

        $this->assertFalse(KnowledgeBaseResource::canDeleteAny());
        $this->get('/admin/knowledge-bases')->assertForbidden();
        Livewire::test(ListKnowledgeBases::class)->assertForbidden();
        $this->assertModelExists($row);
    }
}
