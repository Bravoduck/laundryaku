<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderActivity;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderDeletionService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected array $additionalFeeLinesToSync = [];

    protected array $previousFeeLines = [];

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    public function getTitle(): string
    {
        return 'Ubah Order Laundry';
    }

    public function getBreadcrumb(): string
    {
        return 'Ubah';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->label('Hapus')
                ->modalHeading('Hapus order laundry?')
                ->modalDescription(fn (Order $record): string => OrderResource::getDeleteDescription($record))
                ->modalSubmitActionLabel('Hapus order')
                ->modalCancelActionLabel('Batal')
                ->successNotificationTitle('Order berhasil dihapus')
                ->using(fn (Order $record): bool => app(OrderDeletionService::class)->delete($record, auth()->user())),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['additional_fee_lines'] = OrderResource::getAdditionalFeeLinesForForm($this->record);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->record = $this->record->newQuery()->lockForUpdate()->findOrFail($this->record->getKey());
        $this->record->auditReason = trim($data['change_reason'] ?? '');
        $this->previousFeeLines = OrderResource::getAdditionalFeeLinesForForm($this->record);
        $prepared = OrderResource::prepareFormDataForPersistence($data, $this->record);
        $prepared['data']['intake_revision'] = $this->record->intake_revision + 1;
        $this->record->intake_revision = $prepared['data']['intake_revision'];
        $this->additionalFeeLinesToSync = $prepared['additional_fee_lines'];

        return $prepared['data'];
    }

    protected function afterSave(): void
    {
        OrderResource::syncAdditionalFeeSnapshots($this->record, $this->additionalFeeLinesToSync);
        if ($this->previousFeeLines !== $this->additionalFeeLinesToSync) {
            OrderActivity::create(['order_id' => $this->record->id, 'changed_by' => auth()->id(), 'action' => 'updated',
                'reason' => $this->record->auditReason, 'before_data' => ['additional_fee_lines' => $this->previousFeeLines],
                'after_data' => ['additional_fee_lines' => $this->additionalFeeLinesToSync]]);
        }
        app(LaundryMachineWorkflowService::class)->sendReadyNotificationIfNeeded($this->record);
    }
}
