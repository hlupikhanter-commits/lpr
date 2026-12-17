<?php

namespace App\Observers;

use App\Models\AuditEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class AuditObserver
{
    private const IGNORED = [
        'id', 'created_at', 'updated_at', 'token_hash', 'browser_hash', 'form_hash',
        'visits_count', 'responses_count',
    ];

    public function created(Model $model): void
    {
        $this->record($model, 'create', [], Arr::except($model->getAttributes(), self::IGNORED));
    }

    public function updated(Model $model): void
    {
        $changes = Arr::except($model->getChanges(), self::IGNORED);
        if ($changes !== []) {
            $this->record($model, 'update', Arr::only($model->getRawOriginal(), array_keys($changes)), $changes);
        }
    }

    public function deleted(Model $model): void
    {
        if (array_key_exists('deleted_at', $model->getAttributes())) {
            $this->record($model, 'delete', ['deleted_at' => null], ['deleted_at' => $model->getAttributes()['deleted_at']]);
        } else {
            $this->record($model, 'delete', Arr::except($model->getAttributes(), self::IGNORED), []);
        }
    }

    private function record(Model $model, string $action, array $old, array $new): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $request = request();
            if ($request->is('admin/*', 'admin') && $request->user()) {
                AuditEntry::create([
                    'user_id' => $request->user()->id,
                    'occurred_at' => now(),
                    'ip' => $request->ip(),
                    'action' => $request->attributes->get('audit_action', $action),
                    'entity' => $model->getTable(),
                    'entity_id' => $model->getKey(),
                    'old_values' => (object) $old,
                    'new_values' => (object) $new,
                ]);
            }
        }
    }
}
