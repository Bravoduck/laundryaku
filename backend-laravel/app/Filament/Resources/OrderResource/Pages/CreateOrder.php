<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Services\LaundryMachineWorkflowService;
use App\Services\OrderQueueService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected array $additionalFeeLinesToSync = [];

    public function getTitle(): string
    {
        return 'Tambah Order Laundry';
    }

    public function getBreadcrumb(): string
    {
        return 'Tambah';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $prepared = OrderResource::prepareFormDataForPersistence($data, null);
        $this->additionalFeeLinesToSync = $prepared['additional_fee_lines'];

        return $prepared['data'];
    }

    protected function afterCreate(): void
    {
        OrderResource::syncAdditionalFeeSnapshots($this->record, $this->additionalFeeLinesToSync);
        app(LaundryMachineWorkflowService::class)->sendReadyNotificationIfNeeded($this->record);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $data['order_number'] = Order::generateUniqueOrderNumber();
            $data['queue_number'] = app(OrderQueueService::class)->allocateQueueNumber($data['queue_date']);

            return parent::handleRecordCreation($data);
        }, 3);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
