<?php

namespace App\Services;

use App\Models\KnowledgeBase;
use App\Support\KnowledgeBaseNominal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class KnowledgeBaseBackupService
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    private const FIELDS = ['id', 'question', 'answer', 'category', 'keywords', 'aliases', 'canonical_key', 'response_key', 'is_active', 'is_public', 'needs_review', 'created_at', 'updated_at'];

    public function export(): string
    {
        $this->authorize();

        $rows = $this->rows();

        return $this->encode($rows);
    }

    public function automaticBackups(): array
    {
        $this->authorize();
        $files = array_filter(Storage::disk('local')->files('chatbot-backups'), fn (string $path): bool => $this->isAutomaticBackupPath($path));
        rsort($files);

        return array_combine($files, array_map(function (string $path): string {
            preg_match('/before-import-(\d{8}-\d{6})-/', $path, $matches);

            return Carbon::createFromFormat('Ymd-His', $matches[1])->format('d/m/Y H:i:s');
        }, $files));
    }

    public function readAutomaticBackup(string $path): string
    {
        $this->authorize();
        abort_unless($this->isAutomaticBackupPath($path) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->get($path);
    }

    private function isAutomaticBackupPath(string $path): bool
    {
        return preg_match('/\Achatbot-backups\/before-import-\d{8}-\d{6}-[a-f0-9-]{36}\.json\z/', $path) === 1;
    }

    private function rows(): array
    {
        return KnowledgeBase::query()->orderBy('id')->get()->map(function (KnowledgeBase $row): array {
            $data = $row->only(self::FIELDS);
            $data['created_at'] = $row->getRawOriginal('created_at');
            $data['updated_at'] = $row->getRawOriginal('updated_at');

            return $data;
        })->all();
    }

    private function encode(array $rows): string
    {
        return json_encode([
            'format' => 'laundryaku.knowledge-base',
            'version' => 1,
            'exported_at' => now()->toIso8601String(),
            'count' => count($rows),
            'data' => $rows,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function preview(string $json, string $mode): array
    {
        $this->authorize();
        $parsed = $this->parse($json);
        $plan = $this->plan($parsed['rows'], $mode);

        return array_merge($plan['summary'], ['total' => count($parsed['rows']), 'quarantined' => $parsed['quarantined']]);
    }

    public function restore(string $json, string $mode): array
    {
        $this->authorize();
        $parsed = $this->parse($json);

        return DB::transaction(function () use ($parsed, $mode): array {
            // Lock the catalogue before taking the undo snapshot and planning updates.
            KnowledgeBase::query()->orderBy('id')->lockForUpdate()->get();
            $plan = $this->plan($parsed['rows'], $mode);
            $backup = 'chatbot-backups/before-import-'.now()->format('Ymd-His').'-'.Str::uuid().'.json';
            if (! Storage::disk('local')->put($backup, $this->encode($this->rows()))) {
                throw new \RuntimeException('Cadangan otomatis gagal disimpan. Data Knowledge Base belum diubah.');
            }

            if ($mode === 'replace') {
                // DELETE is transactional; TRUNCATE would implicitly commit on MySQL.
                KnowledgeBase::query()->delete();
                foreach (array_chunk($parsed['rows'], 250) as $chunk) {
                    DB::table('knowledge_bases')->insert(array_map($this->databaseRow(...), $chunk));
                }
            } else {
                foreach ($plan['writes'] as $write) {
                    $row = $write['record'] ?? new KnowledgeBase;
                    $row->fill(collect($write['data'])->except(['id', 'created_at', 'updated_at'])->all());
                    $row->save();
                }
            }

            $sync = app(KnowledgeBaseSyncService::class);
            $sync->markDirty();
            DB::afterCommit(fn () => $sync->markDirty());

            return array_merge($plan['summary'], ['quarantined' => $parsed['quarantined'], 'backup' => $backup]);
        });
    }

    private function parse(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            $this->invalid('File melebihi batas 10 MB.');
        }
        try {
            $payload = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->invalid('JSON tidak valid. Gunakan file JSON hasil Export Knowledge Base.');
        }
        if (! is_array($payload) || ($payload['format'] ?? null) !== 'laundryaku.knowledge-base' || ($payload['version'] ?? null) !== 1) {
            $this->invalid('Format atau versi backup tidak didukung. Gunakan JSON hasil Export Knowledge Base.');
        }
        $validator = Validator::make($payload, [
            'count' => ['required', 'integer', 'min:0', 'max:10000'],
            'data' => ['present', 'array', 'list', 'max:10000'],
            'data.*' => ['required', 'array:'.implode(',', self::FIELDS)],
            'data.*.id' => ['required', 'integer', 'min:1', 'max:2147483647', 'distinct:strict'],
            'data.*.question' => ['required', 'string', 'max:2000'],
            'data.*.answer' => ['required', 'string', 'max:10000'],
            'data.*.category' => ['present', 'nullable', 'string', 'max:255'],
            'data.*.canonical_key' => ['present', 'nullable', 'string', 'max:255'],
            'data.*.response_key' => ['present', 'nullable', Rule::in(array_keys(CustomerAnswerService::RESPONSE_OPTIONS))],
            'data.*.keywords' => ['present', 'nullable', 'array', 'list', 'max:100'],
            'data.*.keywords.*' => ['required', 'string', 'max:2000'],
            'data.*.aliases' => ['present', 'nullable', 'array', 'list', 'max:100'],
            'data.*.aliases.*' => ['required', 'string', 'max:2000'],
            'data.*.is_active' => ['required', 'boolean'],
            'data.*.is_public' => ['required', 'boolean'],
            'data.*.needs_review' => ['required', 'boolean'],
            'data.*.created_at' => ['present', 'nullable', 'date_format:Y-m-d H:i:s'],
            'data.*.updated_at' => ['present', 'nullable', 'date_format:Y-m-d H:i:s'],
        ]);
        if ($validator->fails()) {
            $this->invalid('Isi backup tidak valid: '.$validator->errors()->first());
        }
        if (! is_int($payload['count']) || $payload['count'] !== count($payload['data'])) {
            $this->invalid('Jumlah FAQ dalam file tidak sesuai. Backup mungkin tidak lengkap.');
        }

        $identities = [];
        $quarantined = 0;
        $rows = [];
        foreach ($payload['data'] as $row) {
            if (! is_int($row['id'])) {
                $this->invalid('ID baris FAQ harus berupa bilangan bulat.');
            }
            foreach (['is_active', 'is_public', 'needs_review'] as $flag) {
                if (! is_bool($row[$flag])) {
                    $this->invalid('Status FAQ harus berupa boolean true/false.');
                }
            }
            $identity = $this->identity($row);
            if (isset($identities[$identity])) {
                $this->invalid('File memuat ID FAQ atau pertanyaan tanpa ID FAQ yang duplikat.');
            }
            $identities[$identity] = true;
            if (KnowledgeBaseNominal::usesDatabase($row['response_key'])) {
                $row['answer'] = KnowledgeBaseNominal::routingText($row['response_key']);
            } elseif ($row['response_key'] === null && KnowledgeBaseNominal::containsAmount($row['answer']) && ! $row['needs_review']) {
                // Preserve old text for review without republishing a second price list.
                $row['needs_review'] = true;
                $row['is_public'] = false;
                $quarantined++;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'quarantined' => $quarantined];
    }

    private function plan(array $rows, string $mode): array
    {
        if (! in_array($mode, ['merge', 'replace'], true)) {
            $this->invalid('Pilih mode import yang tersedia.');
        }
        $current = KnowledgeBase::query()->get();
        $summary = ['added' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0];
        if ($mode === 'replace') {
            $summary['removed'] = $current->count();
            $summary['added'] = count($rows);

            return ['summary' => $summary, 'writes' => []];
        }
        $lookup = [];
        foreach ($current as $record) {
            $key = $this->identity($record->toArray());
            if (isset($lookup[$key])) {
                $this->invalid('Data saat ini memiliki ID FAQ atau pertanyaan duplikat. Rapikan duplikat sebelum memakai mode gabungkan.');
            }
            $lookup[$key] = $record;
        }
        $writes = [];
        foreach ($rows as $data) {
            $record = $lookup[$this->identity($data)] ?? null;
            $attributes = collect($data)->except(['id', 'created_at', 'updated_at'])->all();
            if ($record) {
                $record->fill($attributes);
                if (! $record->isDirty()) {
                    $summary['unchanged']++;

                    continue;
                }
                $summary['updated']++;
            } else {
                $summary['added']++;
            }
            $writes[] = ['record' => $record, 'data' => $data];
        }

        return ['summary' => $summary, 'writes' => $writes];
    }

    private function identity(array $row): string
    {
        return filled($row['canonical_key'])
            ? 'key:'.mb_strtolower(trim($row['canonical_key']))
            : 'question:'.mb_strtolower(trim(preg_replace('/\s+/u', ' ', $row['question'])));
    }

    private function databaseRow(array $row): array
    {
        foreach (['keywords', 'aliases'] as $field) {
            $row[$field] = $row[$field] === null ? null : json_encode($row[$field], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        return $row;
    }

    private function authorize(): void
    {
        abort_unless(auth()->user()?->isOwner(), 403);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['backup_file' => $message]);
    }
}
