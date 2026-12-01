<?php

namespace App\Filament\Resources\KnowledgeBaseResource\Pages;

use App\Filament\Resources\KnowledgeBaseResource;
use App\Filament\Widgets\ChatbotReadinessWidget;
use App\Services\KnowledgeBaseBackupService;
use App\Services\KnowledgeBaseSyncService;
use Filament\Actions;
use Filament\Forms\Components;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ListKnowledgeBases extends ListRecords
{
    protected static string $resource = KnowledgeBaseResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderWidgets(): array
    {
        return [ChatbotReadinessWidget::class];
    }

    public function getSubheading(): ?string
    {
        return 'Hanya FAQ berstatus Aktif yang digunakan chatbot. FAQ baru disimpan sebagai Draf; periksa jawabannya sebelum diaktifkan. Harga, biaya, dan diskon mengikuti data master.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('Buat FAQ'),
            Actions\Action::make('exportKnowledgeBase')
                ->label('Export')
                ->tooltip('Cadangkan seluruh FAQ beserta statusnya. Data master dicadangkan terpisah.')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->authorize(fn (): bool => KnowledgeBaseResource::canAccess())
                ->action(function (KnowledgeBaseBackupService $backups) {
                    $json = $backups->export();

                    return response()->streamDownload(fn () => print ($json), 'laundryaku-knowledge-base-'.now()->format('Ymd-His').'.json', ['Content-Type' => 'application/json']);
                }),
            $this->importAction(),
            Actions\ActionGroup::make([
                Actions\Action::make('syncKnowledgeBase')
                    ->label('Sinkronkan FAQ')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->action(function (KnowledgeBaseSyncService $syncService): void {
                        $result = $syncService->syncActiveKnowledgeBase();

                        $notification = Notification::make()
                            ->title($result['success'] ? 'Knowledge base tersinkron' : 'Sinkronisasi gagal')
                            ->body($result['message'].' Data aktif: '.($result['count'] ?? 0).'.');

                        $result['success']
                            ? $notification->success()
                            : $notification->danger();

                        $notification->send();
                    }),
                Actions\Action::make('downloadAutomaticBackup')
                    ->label('Data cadangan')
                    ->icon('heroicon-o-clock')
                    ->authorize(fn (): bool => KnowledgeBaseResource::canAccess())
                    ->form([
                        Components\Select::make('backup')->label('Cadangan otomatis')
                            ->options(fn (): array => app(KnowledgeBaseBackupService::class)->automaticBackups())
                            ->required()->searchable()
                            ->helperText('File ini berisi seluruh FAQ sebelum import. Unduh lalu gunakan Import dengan mode Pulihkan penuh untuk mengembalikan keadaan tersebut.'),
                    ])
                    ->modalSubmitActionLabel('Unduh cadangan')
                    ->action(function (array $data, KnowledgeBaseBackupService $backups) {
                        $json = $backups->readAutomaticBackup($data['backup']);

                        return response()->streamDownload(fn () => print ($json), basename($data['backup']), ['Content-Type' => 'application/json']);
                    }),
            ])->label('Lainnya')->icon('heroicon-o-ellipsis-horizontal')->button()->color('gray'),
        ];
    }

    protected function importAction(): Actions\Action
    {
        return Actions\Action::make('importKnowledgeBase')
            ->label('Import')
            ->tooltip('Pulihkan FAQ beserta statusnya dari file JSON hasil Export. Cadangan otomatis dibuat sebelum import.')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->authorize(fn (): bool => KnowledgeBaseResource::canAccess())
            ->modalHeading('Import / restore Knowledge Base')
            ->modalDescription('Gunakan JSON hasil Export. File diperiksa seluruhnya sebelum perubahan; cadangan otomatis dibuat terlebih dahulu. Data layanan, tarif, promo, order, dan akun tidak termasuk backup ini.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Terapkan import')
            ->form([
                Components\FileUpload::make('backup_file')
                    ->label('File backup JSON')
                    ->acceptedFileTypes(['application/json', 'text/plain'])
                    ->maxSize(10240)->required()->storeFiles(false)->live()
                    ->afterStateUpdated(fn (Set $set) => $set('confirm_import', false))
                    ->helperText('Maksimal 10 MB dan 10.000 FAQ. Seluruh status publikasi ikut dipulihkan.'),
                Components\Radio::make('mode')->label('Cara memulihkan')
                    ->options(['merge' => 'Gabungkan FAQ', 'replace' => 'Pulihkan penuh'])
                    ->descriptions([
                        'merge' => 'Tambah FAQ baru dan perbarui yang cocok berdasarkan ID FAQ; jika ID FAQ kosong, cocokkan pertanyaan. FAQ lain tetap tersimpan.',
                        'replace' => 'Hapus seluruh FAQ saat ini, lalu ganti dengan isi backup beserta ID dan statusnya. FAQ yang tidak ada dalam backup akan hilang.',
                    ])->default('merge')->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('confirm_import', false)),
                Components\Placeholder::make('import_preview')->label('Ringkasan sebelum import')
                    ->content(function (Get $get): string {
                        $file = $this->temporaryFile($get('backup_file'));
                        if (! $file) {
                            return 'Unggah file untuk melihat jumlah FAQ dan perubahan yang akan diterapkan.';
                        }
                        try {
                            $summary = app(KnowledgeBaseBackupService::class)->preview($file->get(), $get('mode') ?? 'merge');
                        } catch (ValidationException $exception) {
                            return $exception->validator->errors()->first();
                        }

                        return 'Isi backup: '.$summary['total'].' FAQ. Ditambahkan: '.$summary['added'].', diperbarui: '.$summary['updated'].', tetap: '.$summary['unchanged'].', dihapus: '.$summary['removed'].'. FAQ teks nominal yang dialihkan ke draf: '.$summary['quarantined'].'. FAQ berstatus Aktif dalam backup akan langsung digunakan chatbot.';
                    }),
                Components\Checkbox::make('confirm_import')
                    ->label(fn (Get $get): string => $get('mode') === 'replace'
                        ? 'Saya memahami seluruh FAQ saat ini akan diganti, dan status publikasi mengikuti backup.'
                        : 'Saya memahami FAQ yang cocok akan diperbarui, dan status publikasi mengikuti backup.')
                    ->accepted()->required(),
            ])
            ->action(function (array $data, KnowledgeBaseBackupService $backups): void {
                $file = $this->temporaryFile($data['backup_file']);
                if (! $file) {
                    throw ValidationException::withMessages(['mountedActionsData.0.backup_file' => 'Unggah file backup JSON terlebih dahulu.']);
                }
                try {
                    $result = $backups->restore($file->get(), $data['mode']);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['mountedActionsData.0.backup_file' => $exception->validator->errors()->first()]);
                } catch (\Throwable $exception) {
                    report($exception);
                    Notification::make()->title('Import gagal; perubahan dibatalkan')
                        ->body('Data belum dipulihkan. Periksa penyimpanan cadangan dan log aplikasi, lalu coba kembali.')
                        ->danger()->send();

                    return;
                }
                $this->resetTable();
                Notification::make()->title('Knowledge Base berhasil dipulihkan')
                    ->body('Ditambahkan: '.$result['added'].', diperbarui: '.$result['updated'].', tetap: '.$result['unchanged'].', dihapus: '.$result['removed'].'. Dialihkan ke draf: '.$result['quarantined'].'. Cadangan sebelumnya tersedia di Lainnya → Data cadangan. Indeks FAQ akan disinkronkan pada pertanyaan berikutnya; Anda juga dapat memilih Sinkronkan FAQ.')
                    ->success()->persistent()->send();
            });
    }

    protected function temporaryFile(mixed $state): ?TemporaryUploadedFile
    {
        if (is_array($state)) {
            $state = reset($state);
        }

        return $state instanceof TemporaryUploadedFile ? $state : null;
    }
}
