<?php

namespace App\Observers;

use App\Services\DashboardInsightService;
use Illuminate\Database\Eloquent\Model;

class DashboardSnapshotObserver
{
    public function saved(Model $model): void
    {
        $this->invalidate($model);
    }

    public function deleted(Model $model): void
    {
        $this->invalidate($model);
    }

    private function invalidate(Model $model): void
    {
        $insights = app(DashboardInsightService::class);
        $insights->forgetOperationalSnapshots();

        // A concurrent reader may repopulate the cache before a transaction commits.
        $model->getConnection()->afterCommit(fn () => $insights->forgetOperationalSnapshots());
    }
}
