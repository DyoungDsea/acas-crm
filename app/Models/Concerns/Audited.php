<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

// Add `use Audited;` to a model to record who created, changed or
// deleted each row. Passwords, tokens and timestamps are never logged.
// A failure to write the log never blocks the real save.
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => $m->writeAudit('created', $m->getAttributes()));
        static::updated(function ($m) {
            $diff = [];
            foreach ($m->getChanges() as $field => $new) {
                $diff[$field] = [$m->getOriginal($field), $new];
            }
            if ($diff) {
                $m->writeAudit('updated', $diff);
            }
        });
        static::deleted(fn ($m) => $m->writeAudit('deleted', null));
    }

    protected function writeAudit(string $event, ?array $changes): void
    {
        try {
            $skip = ['password', 'remember_token', 'updated_at', 'created_at', 'deleted_at'];
            if ($changes) {
                $changes = array_diff_key($changes, array_flip($skip));
            }

            AuditLog::create([
                'company_id' => $this->company_id ?? null,
                'user_id' => auth()->id(),
                'event' => $event,
                'auditable_type' => class_basename($this),
                'auditable_id' => (string) $this->getKey(),
                'summary' => $this->auditSummary(),
                'changes' => $changes ?: null,
                'ip' => request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // A human label for the log line; models can override.
    protected function auditSummary(): ?string
    {
        foreach (['order_number', 'quotation_number', 'receipt_number', 'name', 'description', 'title'] as $field) {
            if (! empty($this->{$field})) {
                return (string) $this->{$field};
            }
        }

        return null;
    }
}
