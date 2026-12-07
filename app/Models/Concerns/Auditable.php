<?php

namespace App\Models\Concerns;

use App\Support\Audit;

/**
 * Records created / updated / deleted / restored in the audit log, with a before→after list of fields.
 *
 * A model can set:
 *   protected array $auditExcept = [...];   fields that are never logged (noisy ones such as last_login_at)
 *   protected array $auditRedact = [...];   fields logged as "changed" but without their values (passwords, health data)
 *   protected bool  $auditRedactAll = true; log which fields changed, never any values
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($model) => $model->writeAudit('created'));
        static::updated(fn ($model) => $model->writeAudit('updated'));
        static::deleted(fn ($model) => $model->writeAudit('deleted'));

        if (in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restored(fn ($model) => $model->writeAudit('restored'));
        }
    }

    /** Human label for descriptions, e.g. "Priya Sharma (priya@example.com)". */
    public function auditLabel(): string
    {
        $name = $this->getAttribute('name') ?? $this->getAttribute('email');

        return class_basename($this).' #'.$this->getKey().($name ? " ({$name})" : '');
    }

    private function writeAudit(string $event): void
    {
        $changes = $this->auditChanges($event);

        // An update that only touched ignored fields is not worth a line.
        if ($event === 'updated' && $changes === []) {
            return;
        }

        $fields = $changes ? ': '.implode(', ', array_keys($changes)) : '';

        Audit::record(
            strtolower(class_basename($this)).'.'.$event,
            $this,
            "{$this->auditLabel()} {$event}{$fields}",
            $changes,
        );
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function auditChanges(string $event): array
    {
        if ($event === 'deleted' || $event === 'restored') {
            return [];
        }

        $except = array_merge(['updated_at', 'created_at', 'deleted_at', 'id'], $this->auditExcept ?? []);
        $redact = $this->auditRedact ?? [];
        $redactAll = $this->auditRedactAll ?? false;

        $source = $event === 'created' ? $this->getAttributes() : $this->getChanges();
        $out = [];

        foreach ($source as $field => $new) {
            if (in_array($field, $except, true)) {
                continue;
            }

            $hide = $redactAll || in_array($field, $redact, true);
            $old = $event === 'created' ? null : $this->getOriginal($field);

            $out[$field] = $hide ? ['[hidden]', '[hidden]'] : [$this->auditScalar($old), $this->auditScalar($new)];
        }

        return $out;
    }

    private function auditScalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_array($value) => json_encode($value),
            is_string($value) => mb_substr($value, 0, 200),
            default => $value,
        };
    }
}
