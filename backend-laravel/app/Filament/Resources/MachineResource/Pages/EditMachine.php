<?php

namespace App\Filament\Resources\MachineResource\Pages;

use App\Filament\Resources\MachineResource;
use App\Models\Machine;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditMachine extends EditRecord
{
    protected static string $resource = MachineResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Ubah Mesin Laundry';
    }

    public function getBreadcrumb(): string
    {
        return 'Ubah';
    }

    protected function beforeValidate(): void
    {
        $this->record = $this->record->newQuery()->lockForUpdate()->findOrFail($this->record->getKey());

        if ($this->record->isInUse()) {
            throw ValidationException::withMessages([
                'data.name' => 'Mesin sedang digunakan. Selesaikan proses mesin sebelum mengubah datanya.',
            ]);
        }
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! $this->record->isProcessing() && in_array($data['status'] ?? '', ['washing', 'drying'], true)) {
            throw ValidationException::withMessages([
                'data.status' => 'Proses mesin sudah berubah. Muat ulang halaman sebelum menyimpan.',
            ]);
        }

        return MachineResource::normalizeFormData($data, $this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->disabled(fn (): bool => $this->record->isInUse())
                ->tooltip(fn (): ?string => $this->record->isInUse() ? 'Selesaikan proses mesin sebelum menghapusnya.' : null)
                ->modalDescription('Mesin akan dihapus dari daftar dan tidak dapat digunakan untuk order baru. Riwayat proses pada order sebelumnya tetap tersimpan.')
                ->using(function (Machine $record): bool {
                    try {
                        return (bool) $record->delete();
                    } catch (\LogicException $exception) {
                        Notification::make()
                            ->title('Mesin tidak dapat dihapus')
                            ->body($exception->getMessage())
                            ->warning()
                            ->send();

                        return false;
                    }
                }),
        ];
    }

    protected function getSaveFormAction(): Actions\Action
    {
        return parent::getSaveFormAction()
            ->visible(fn (): bool => ! $this->record->isInUse());
    }
}
