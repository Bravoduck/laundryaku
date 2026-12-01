<?php

namespace Tests\Feature;

use App\Filament\Resources\KnowledgeBaseResource;
use App\Filament\Resources\KnowledgeBaseResource\Pages\EditKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\ListKnowledgeBases;
use App\Models\KnowledgeBase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeBaseStatusUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
    }

    public function test_every_legacy_flag_combination_belongs_to_exactly_one_status(): void
    {
        $groups = ['published' => [], 'draft' => [], 'inactive' => []];
        foreach ([false, true] as $review) {
            foreach ([false, true] as $public) {
                foreach ([false, true] as $active) {
                    $row = KnowledgeBase::create([
                        'question' => 'FAQ '.(int) $review.(int) $public.(int) $active,
                        'answer' => 'Hubungi kasir untuk konfirmasi.',
                        'category' => 'lainnya',
                        'needs_review' => $review,
                        'is_public' => $public,
                        'is_active' => $active,
                    ]);
                    $state = $review ? 'draft' : ($active && $public ? 'published' : 'inactive');
                    $groups[$state][] = $row;
                    $this->assertSame($state, KnowledgeBaseResource::publicationState($row));
                    $this->assertSame(
                        ['published' => 'Aktif', 'draft' => 'Draf', 'inactive' => 'Nonaktif'][$state],
                        KnowledgeBaseResource::usageStatus($row),
                    );
                }
            }
        }

        $all = KnowledgeBase::all();
        $page = Livewire::test(ListKnowledgeBases::class)->assertCanSeeTableRecords($all);
        $this->assertSame([], $page->instance()->getTabs());
        foreach ($groups as $state => $rows) {
            $page->filterTable('publication_status', $state)
                ->assertCanSeeTableRecords($rows)
                ->assertCanNotSeeTableRecords($all->whereNotIn('id', collect($rows)->pluck('id')));
        }
        $page->resetTableFilters()->assertCanSeeTableRecords($all);
        // Existing bookmarked tab URLs must not hide records in the new single list.
        foreach (['customer', 'review', 'private', 'all'] as $oldTab) {
            $page->set('activeTab', $oldTab)->assertCanSeeTableRecords($all);
        }
        $this->assertSame($groups['published'][0]->id, KnowledgeBase::customerVisible()->sole()->id);
    }

    public function test_editing_legacy_private_faq_preserves_flags_and_does_not_activate_it(): void
    {
        $row = KnowledgeBase::create([
            'question' => 'Catatan lama?', 'answer' => 'Hubungi kasir.', 'category' => 'lainnya',
            'needs_review' => false, 'is_public' => false, 'is_active' => true,
        ]);
        Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])
            ->assertSet('data.publication_status', 'inactive')
            ->fillForm(['question' => 'Catatan diperbarui?'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('Catatan diperbarui?', $row->fresh()->question);
        $this->assertTrue($row->fresh()->is_active);
        $this->assertFalse($row->fresh()->is_public);
        $this->assertFalse($row->fresh()->needs_review);
        $this->assertSame(0, KnowledgeBase::customerVisible()->count());
    }
}
