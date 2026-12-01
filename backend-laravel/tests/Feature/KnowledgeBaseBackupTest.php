<?php

namespace Tests\Feature;

use App\Filament\Resources\KnowledgeBaseResource\Pages\CreateKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\EditKnowledgeBase;
use App\Filament\Resources\KnowledgeBaseResource\Pages\ListKnowledgeBases;
use App\Models\KnowledgeBase;
use App\Models\Service;
use App\Models\User;
use App\Services\CosineSimilarityService;
use App\Services\KnowledgeBaseBackupService;
use App\Services\LaundryChatbotService;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class KnowledgeBaseBackupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->owner()->create());
        Storage::fake('local');
    }

    private function faq(array $overrides = []): KnowledgeBase
    {
        return KnowledgeBase::create(array_merge([
            'question' => 'Bagaimana mencuci selimut?', 'answer' => 'Konfirmasi bahan selimut kepada kasir.',
            'category' => 'perawatan', 'keywords' => ['selimut'], 'aliases' => ['cuci selimut'],
            'canonical_key' => null, 'response_key' => null,
            'is_active' => true, 'is_public' => true, 'needs_review' => false,
        ], $overrides));
    }

    public function test_export_replace_round_trip_preserves_all_faq_fields_and_does_not_touch_master(): void
    {
        $this->faq(['canonical_key' => 'blankets']);
        $this->faq(['question' => 'Harga lama?', 'answer' => 'Rp 8.000/kg', 'needs_review' => true, 'is_public' => false]);
        $this->faq(['question' => 'Catatan internal?', 'is_public' => false]);
        $this->faq(['question' => 'FAQ nonaktif?', 'is_active' => false]);
        $master = Service::create(['name' => 'Setrika', 'price_per_kg' => 6000, 'is_active' => true]);
        $backups = app(KnowledgeBaseBackupService::class);
        $original = $backups->export();
        $expected = json_decode($original, true)['data'];
        $this->assertCount(4, $expected);
        $this->faq(['question' => 'FAQ baru di luar backup?']);
        $beforeImport = json_decode($backups->export(), true)['data'];
        $revision = Cache::get('laundryaku.knowledge_base.revision');
        $result = $backups->restore($original, 'replace');
        $this->assertSame($expected, json_decode($backups->export(), true)['data']);
        $this->assertSame($beforeImport, json_decode($backups->readAutomaticBackup($result['backup']), true)['data']);
        $this->assertSame(5, $result['removed']);
        $this->assertSame(4, $result['added']);
        $this->assertNotSame($revision, Cache::get('laundryaku.knowledge_base.revision'));
        $this->assertSame('6000.00', $master->fresh()->price_per_kg);
        $this->assertSame(1, Service::count());
    }

    public function test_merge_matches_canonical_or_question_and_is_idempotent(): void
    {
        $canonical = $this->faq(['canonical_key' => 'blankets']);
        $question = $this->faq(['question' => 'Cara menyampaikan komplain?']);
        $backups = app(KnowledgeBaseBackupService::class);
        $payload = json_decode($backups->export(), true);
        $payload['data'][0]['answer'] = 'Jawaban kebijakan terbaru.';
        $payload['data'][0]['id'] = 900; // Source DB IDs never identify merge targets.
        $payload['data'][1]['answer'] = 'Silakan datang ke kasir.';
        $this->faq(['question' => 'FAQ lain tetap ada?']);
        $json = json_encode($payload);
        $preview = $backups->preview($json, 'merge');
        $this->assertSame(2, $preview['updated']);
        $this->assertSame('Konfirmasi bahan selimut kepada kasir.', $canonical->fresh()->answer);
        $result = $backups->restore($json, 'merge');
        $this->assertSame(2, $result['updated']);
        $this->assertSame('Jawaban kebijakan terbaru.', $canonical->fresh()->answer);
        $this->assertSame('Silakan datang ke kasir.', $question->fresh()->answer);
        $this->assertSame(3, KnowledgeBase::count());
        $this->assertSame(2, $backups->restore($json, 'merge')['unchanged']);
        $this->assertSame(3, KnowledgeBase::count());
    }

    public function test_restore_rejects_invalid_files_without_any_database_or_backup_writes(): void
    {
        $this->faq();
        $backups = app(KnowledgeBaseBackupService::class);
        $original = json_decode($backups->export(), true);
        $cases = ['{invalid', '[]', str_repeat('x', KnowledgeBaseBackupService::MAX_BYTES + 1)];
        foreach (['version', 'count', 'response_key', 'aliases', 'flag', 'extra', 'duplicate_id', 'duplicate_key', 'missing_answer'] as $case) {
            $payload = $original;
            match ($case) {
                'version' => $payload['version'] = 999,
                'count' => $payload['count'] = 2,
                'response_key' => $payload['data'][0]['response_key'] = 'private_accounts',
                'aliases' => $payload['data'][0]['aliases'] = ['nested' => ['value']],
                'flag' => $payload['data'][0]['is_public'] = 'true',
                'extra' => $payload['data'][0]['role'] = 'owner',
                'missing_answer' => $payload['data'][0]['answer'] = '',
                default => null,
            };
            if (in_array($case, ['duplicate_id', 'duplicate_key'])) {
                $payload['data'][] = $payload['data'][0];
                if ($case === 'duplicate_key') {
                    $payload['data'][1]['id'] = 999;
                }
                $payload['count'] = 2;
            }
            $cases[] = json_encode($payload);
        }
        foreach ($cases as $json) {
            try {
                $backups->restore($json, 'replace');
                $this->fail('Malformed backup was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('backup_file', $exception->errors());
            }
            $this->assertSame($original['data'], json_decode($backups->export(), true)['data']);
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_merge_inserts_new_faq_without_overwriting_an_unrelated_numeric_id(): void
    {
        $existing = $this->faq(['canonical_key' => 'existing']);
        $backups = app(KnowledgeBaseBackupService::class);
        $payload = json_decode($backups->export(), true);
        $payload['data'][0]['canonical_key'] = 'new-policy';
        $payload['data'][0]['question'] = 'Bagaimana kebijakan noda?';
        $json = json_encode($payload);
        $this->assertSame(1, $backups->preview($json, 'merge')['added']);
        $result = $backups->restore($json, 'merge');
        $this->assertSame(1, $result['added']);
        $this->assertSame('existing', $existing->fresh()->canonical_key);
        $this->assertNotSame($existing->id, KnowledgeBase::where('canonical_key', 'new-policy')->firstOrFail()->id);
        $this->assertSame(1, $backups->restore($json, 'merge')['unchanged']);
        $this->assertSame(2, KnowledgeBase::count());
    }

    public function test_restored_nominal_text_is_quarantined_and_dynamic_nominals_are_discarded(): void
    {
        $manual = $this->faq();
        $dynamic = $this->faq(['question' => 'Berapa harga?', 'response_key' => 'prices']);
        $backups = app(KnowledgeBaseBackupService::class);
        $payload = json_decode($backups->export(), true);
        $payload['data'][0]['answer'] = 'Harga Rp 8.000/kg';
        $payload['data'][1]['answer'] = 'Harga lama Rp 99.000/kg';
        $json = json_encode($payload);
        $this->assertSame(1, $backups->preview($json, 'replace')['quarantined']);
        $backups->restore($json, 'replace');
        $this->assertTrue($manual->fresh()->needs_review);
        $this->assertFalse($manual->fresh()->is_public);
        $this->assertSame('Harga Rp 8.000/kg', $manual->fresh()->answer);
        $this->assertSame(KnowledgeBaseNominal::routingText('prices'), $dynamic->fresh()->answer);
        $this->assertSame([$dynamic->id], KnowledgeBase::customerVisible()->pluck('id')->all());
    }

    public function test_stale_nlp_cannot_use_an_id_reassigned_to_a_different_restored_faq(): void
    {
        $row = $this->faq(['canonical_key' => 'blankets']);
        $stale = ['matched_id' => $row->id, 'matched_question' => $row->question,
            'canonical_key' => 'blankets', 'category' => $row->category,
            'score' => 0.9, 'is_confident' => true, 'answer' => $row->answer];
        $backups = app(KnowledgeBaseBackupService::class);
        $payload = json_decode($backups->export(), true);
        $payload['data'][0]['question'] = 'Bagaimana menyampaikan komplain?';
        $payload['data'][0]['canonical_key'] = 'complaint';
        $payload['data'][0]['answer'] = 'Datang ke kasir untuk komplain.';
        $backups->restore(json_encode($payload), 'replace');
        $this->mock(CosineSimilarityService::class)->shouldReceive('getBestAnswer')->twice()->andReturn($stale);
        $reply = app(LaundryChatbotService::class)->getReply('cuci selimut');
        $this->assertSame('knowledge_unavailable', $reply['response_type']);
        $this->assertStringNotContainsString('komplain', $reply['answer']);
        // The key check also catches an identity change even if question text is reused.
        $row->fresh()->update(['question' => $stale['matched_question']]);
        $this->assertSame('knowledge_unavailable', app(LaundryChatbotService::class)->getReply('cuci selimut')['response_type']);
    }

    public function test_empty_full_restore_is_explicitly_supported_and_backed_up(): void
    {
        $backups = app(KnowledgeBaseBackupService::class);
        $empty = $backups->export();
        $this->faq();
        $this->assertSame(1, $backups->preview($empty, 'replace')['removed']);
        $result = $backups->restore($empty, 'replace');
        $this->assertSame(0, KnowledgeBase::count());
        $this->assertSame(1, json_decode($backups->readAutomaticBackup($result['backup']), true)['count']);
    }

    public function test_backup_failure_aborts_import_and_database_failure_rolls_back(): void
    {
        $row = $this->faq();
        $backups = app(KnowledgeBaseBackupService::class);
        $json = $backups->export();
        $filesystem = Storage::getFacadeRoot();
        Storage::shouldReceive('disk')->with('local')->andReturnSelf();
        Storage::shouldReceive('put')->andReturn(false);
        try {
            $backups->restore($json, 'replace');
            $this->fail('Failed backup did not abort import.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cadangan otomatis gagal', $exception->getMessage());
        }
        $this->assertSame($row->answer, $row->fresh()->answer);
        Storage::swap($filesystem);
        Storage::fake('local');
        DB::statement("CREATE TRIGGER reject_kb_restore BEFORE INSERT ON knowledge_bases BEGIN SELECT RAISE(ABORT, 'simulated insert failure'); END");
        try {
            $backups->restore($json, 'replace');
            $this->fail('Failed insert did not abort import.');
        } catch (QueryException) {
            $this->assertSame(1, KnowledgeBase::count());
            $this->assertSame($row->answer, $row->fresh()->answer);
            $this->assertCount(1, $backups->automaticBackups());
        }
    }

    public function test_staff_and_guests_cannot_export_restore_or_read_private_backups(): void
    {
        $json = app(KnowledgeBaseBackupService::class)->export();
        foreach ([User::factory()->staff()->create(), null] as $user) {
            if ($user) {
                $this->actingAs($user);
            } else {
                auth()->logout();
            }
            foreach (['export', 'preview', 'restore', 'automaticBackups', 'readAutomaticBackup'] as $method) {
                try {
                    match ($method) {
                        'preview', 'restore' => app(KnowledgeBaseBackupService::class)->$method($json, 'replace'),
                        'readAutomaticBackup' => app(KnowledgeBaseBackupService::class)->$method('../.env'),
                        default => app(KnowledgeBaseBackupService::class)->$method(),
                    };
                    $this->fail('Unauthorized backup access allowed.');
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode());
                }
            }
        }
    }

    public function test_owner_cannot_read_an_arbitrary_storage_file_as_backup(): void
    {
        Storage::disk('local')->put('secret.txt', 'private');
        $this->expectException(HttpException::class);
        app(KnowledgeBaseBackupService::class)->readAutomaticBackup('secret.txt');
    }

    public function test_new_faq_is_a_draft_and_owner_can_publish_or_withdraw_it(): void
    {
        Livewire::test(CreateKnowledgeBase::class)
            ->fillForm(['question' => 'Bagaimana komplain?', 'answer' => 'Datang ke kasir.', 'category' => 'keluhan'])
            ->call('create')->assertHasNoFormErrors();
        $row = KnowledgeBase::firstOrFail();
        $this->assertTrue($row->needs_review);
        $this->assertFalse($row->is_public);
        $this->assertSame(0, KnowledgeBase::customerVisible()->count());
        foreach (['published', 'inactive', 'draft'] as $state) {
            Livewire::test(EditKnowledgeBase::class, ['record' => $row->id])
                ->set('data.publication_status', $state)->call('save')->assertHasNoFormErrors();
            $this->assertSame($state === 'published' ? 1 : 0, KnowledgeBase::customerVisible()->count());
            $this->assertSame($state === 'draft', $row->fresh()->needs_review);
            $this->assertSame($state !== 'inactive', $row->fresh()->is_active);
        }
    }

    public function test_livewire_import_requires_confirmation_and_exports_all_statuses(): void
    {
        $this->faq(['needs_review' => true, 'is_public' => false]);
        $json = app(KnowledgeBaseBackupService::class)->export();
        $file = UploadedFile::fake()->createWithContent('backup.json', $json);
        Livewire::test(ListKnowledgeBases::class)->callAction('exportKnowledgeBase')
            ->assertFileDownloaded();
        Livewire::test(ListKnowledgeBases::class)
            ->callAction('importKnowledgeBase', data: ['backup_file' => $file, 'mode' => 'replace', 'confirm_import' => false])
            ->assertHasActionErrors(['confirm_import']);
        $this->assertSame([], Storage::disk('local')->files('chatbot-backups'));
        Livewire::test(ListKnowledgeBases::class)
            ->callAction('importKnowledgeBase', data: ['backup_file' => $file, 'mode' => 'replace', 'confirm_import' => true])
            ->assertHasNoActionErrors()->assertNotified('Knowledge Base berhasil dipulihkan');
        $this->assertSame(1, KnowledgeBase::where('needs_review', true)->count());
        $backup = array_key_first(app(KnowledgeBaseBackupService::class)->automaticBackups());
        Livewire::test(ListKnowledgeBases::class)
            ->callAction('downloadAutomaticBackup', data: ['backup' => $backup])
            ->assertHasNoActionErrors()->assertFileDownloaded(basename($backup));
    }

    public function test_livewire_invalid_file_displays_a_field_error_and_does_not_restore(): void
    {
        $this->faq();
        Livewire::test(ListKnowledgeBases::class)
            ->callAction('importKnowledgeBase', data: [
                'backup_file' => UploadedFile::fake()->createWithContent('bad.json', '{bad'),
                'mode' => 'replace', 'confirm_import' => true,
            ])->assertHasActionErrors(['backup_file']);
        $this->assertSame(1, KnowledgeBase::count());
        $this->assertSame([], Storage::disk('local')->files('chatbot-backups'));
    }
}
