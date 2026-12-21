<?php

namespace App\Models\Concerns;

use App\Support\RecordKey;

/** Web addresses show an unguessable key instead of the record's number. */
trait HasRecordKey
{
    public function getRouteKey(): mixed
    {
        return static::keyFor($this->getKey());
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return $field
            ? parent::resolveRouteBindingQuery($query, $value, $field)
            : $query->whereKey(static::idFromKey($value) ?? 0);
    }

    public static function keyFor(?int $id): ?string
    {
        return $id === null ? null : RecordKey::encode(static::class, $id);
    }

    /** For keys in the query part of an address, like ?customer_id=. */
    public static function idFromKey(mixed $key): ?int
    {
        return RecordKey::decode(static::class, $key);
    }

    /** The record a key stands for; 404 when there is none this user may see. */
    public static function findByKey(mixed $key): static
    {
        return static::query()->findOrFail(static::idFromKey($key) ?? 0);
    }
}
