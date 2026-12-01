<?php

namespace App\Filament\Resources\OutletSettingResource\Pages;

use App\Filament\Resources\OutletSettingResource;
use App\Services\OutletOperatingHours;
use Filament\Actions\Action;
use Filament\Forms\Components\Component;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;

class EditOutletSetting extends EditRecord
{
    protected static string $resource = OutletSettingResource::class;

    protected static string $view = 'filament.resources.outlet-settings.manage';

    protected ?bool $hasUnsavedDataChangesAlert = true;

    #[Locked]
    public string $recordVersion = '';

    protected bool $outletWasUpdated = false;

    public function getTitle(): string
    {
        return 'Pengaturan Outlet';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string
    {
        return OutletSettingResource::canEdit($this->getRecord())
            ? 'Kelola profil, jam operasional, dan pembayaran outlet Anda. Perubahan berlaku setelah disimpan.'
            : 'Akses hanya baca. Perubahan pengaturan hanya dapat dilakukan oleh pemilik laundry.';
    }

    public function form(Form $form): Form
    {
        return $form->disabled(fn (): bool => ! OutletSettingResource::canEdit($this->getRecord()));
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['weekly_hours'] ??= OutletOperatingHours::legacySchedule($data['weekday_hours'] ?? null, $data['weekend_hours'] ?? null);

        return $data;
    }

    protected function afterFill(): void
    {
        $this->recordVersion = $this->versionOf($this->getRecord());
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        Gate::authorize('update', $this->getRecord());

        $this->outletWasUpdated = false;

        if ($this->savedDataHash === $this->hashFormData($this->data)) {
            return;
        }

        parent::save(shouldRedirect: false, shouldSendSavedNotification: $shouldSendSavedNotification);
    }

    protected function rememberData(): void
    {
        $this->savedDataHash = $this->hashFormData($this->data);
    }

    private function hashFormData(array $data): string
    {
        if (preg_match('/^-?\d+$/D', (string) ($data['pickup_radius_km'] ?? ''))) {
            $data['pickup_radius_km'] = (int) $data['pickup_radius_km'];
        }

        // The time picker includes a date internally; outlet hours only compare the time.
        foreach (['weekly_hours', 'special_hours'] as $group) {
            foreach ($data[$group] ?? [] as $key => $hours) {
                foreach (['opens_at', 'closes_at'] as $field) {
                    if (preg_match('/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2}):\d{2}$/D', (string) ($hours[$field] ?? ''), $matches)) {
                        $data[$group][$key][$field] = $matches[1];
                    }
                }
            }
        }

        return md5(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR));
    }

    public function saveFormComponentOnly(Component $component): void
    {
        Gate::authorize('update', $this->getRecord());
        parent::saveFormComponentOnly($component);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        Gate::authorize('update', $record);

        $latest = $record->newQuery()->lockForUpdate()->findOrFail($record->getKey());

        if ($this->recordVersion !== $this->versionOf($latest)) {
            Notification::make()
                ->warning()
                ->persistent()
                ->title('Pengaturan sudah berubah')
                ->body('Ada perubahan yang disimpan dari sesi lain. Salin perubahan Anda bila diperlukan, lalu klik Batalkan perubahan untuk memuat data terbaru sebelum mengedit kembali.')
                ->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }

        $latest->fill($data);

        if ($latest->isDirty()) {
            $latest->save();
            $this->outletWasUpdated = true;
        }

        $this->record = $latest;

        return $latest;
    }

    protected function afterSave(): void
    {
        $this->fillForm();
    }

    protected function getFormActions(): array
    {
        if (! OutletSettingResource::canEdit($this->getRecord())) {
            return [];
        }

        return [
            $this->getSaveFormAction()
                ->label('Simpan perubahan')
                ->icon('heroicon-o-check')
                ->extraAttributes(['x-bind:disabled' => '! dirty']),
            Action::make('discard')
                ->label('Batalkan perubahan')
                ->color('gray')
                ->extraAttributes(['x-bind:disabled' => '! dirty'])
                ->requiresConfirmation()
                ->modalHeading('Batalkan perubahan?')
                ->modalDescription('Perubahan yang belum disimpan akan dibuang. Formulir akan menampilkan kembali pengaturan terbaru yang tersimpan.')
                ->modalSubmitActionLabel('Ya, batalkan perubahan')
                ->modalCancelActionLabel('Lanjutkan mengedit')
                ->action(function (): void {
                    Gate::authorize('update', $this->getRecord());
                    $this->getRecord()->refresh();
                    $this->fillForm();
                    $this->resetValidation();
                    $this->rememberData();
                }),
        ];
    }

    private function versionOf(Model $record): string
    {
        return hash('sha256', json_encode($record->getAttributes(), JSON_THROW_ON_ERROR));
    }

    protected function getSavedNotification(): ?Notification
    {
        if (! $this->outletWasUpdated) {
            return null;
        }

        return Notification::make()
            ->success()
            ->title('Pengaturan outlet tersimpan')
            ->body('Tersimpan pada '.$this->getRecord()->updated_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i').'. Chatbot otomatis menggunakan pengaturan terbaru.');
    }
}
