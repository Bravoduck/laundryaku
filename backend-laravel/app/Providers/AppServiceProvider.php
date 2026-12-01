<?php

namespace App\Providers;

use App\Models\AdditionalFee;
use App\Models\KnowledgeBase;
use App\Models\Machine;
use App\Models\Order;
use App\Models\OrderMachineAssignment;
use App\Models\OutletSetting;
use App\Models\PaymentStatusAudit;
use App\Models\Promo;
use App\Models\Service;
use App\Observers\DashboardSnapshotObserver;
use App\Observers\OrderActivityObserver;
use App\Policies\KnowledgeBasePolicy;
use App\Policies\MachinePolicy;
use App\Policies\MasterLaundryPolicy;
use App\Policies\OrderPolicy;
use App\Policies\OwnerOnlyPolicy;
use App\Services\CosineSimilarityService;
use Filament\Forms\Components\DateTimePicker;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app()->singleton(CosineSimilarityService::class);

        // Browser-native controls may show AM/PM according to the device locale.
        DateTimePicker::configureUsing(static function (DateTimePicker $picker): void {
            if (! $picker->hasTime()) {
                return;
            }

            $picker->native(false)->locale('id')->displayFormat(
                static fn (DateTimePicker $component): string => ($component->hasDate() ? 'd/m/Y ' : '').'H:i'.($component->hasSeconds() ? ':s' : ''),
            );
        });

        // Payment services write via the query builder; their audit event also clears snapshots.
        foreach ([Order::class, Machine::class, OrderMachineAssignment::class, PaymentStatusAudit::class] as $model) {
            $model::observe(DashboardSnapshotObserver::class);
        }

        Gate::policy(Order::class, OrderPolicy::class);
        Order::observe(OrderActivityObserver::class);
        Gate::policy(Machine::class, MachinePolicy::class);
        Gate::policy(AdditionalFee::class, MasterLaundryPolicy::class);
        Gate::policy(KnowledgeBase::class, KnowledgeBasePolicy::class);
        Gate::policy(OutletSetting::class, MasterLaundryPolicy::class);
        Gate::policy(Promo::class, MasterLaundryPolicy::class);
        Gate::policy(Service::class, MasterLaundryPolicy::class);
    }
}
