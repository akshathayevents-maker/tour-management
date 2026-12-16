<?php

namespace App\Rules;

use App\Models\Supplier;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;

/**
 * One supplier per name, kind and place in a company. "Ibis" and " ibis "
 * in Kodaikanal are the same hotel; "Ibis" in Ooty is another one.
 */
class NotAlreadyASupplier implements ValidationRule
{
    public function __construct(
        private readonly ?string $type,
        private readonly ?string $location,
        private readonly ?int $except = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        $same = self::find($value, $this->type, $this->location, $this->except);

        if ($same) {
            $where = $same->operating_location ? " in {$same->operating_location}" : '';
            $fail("You already have \"{$same->name}\"{$where}. Use that one, or add a word to tell them apart (like \"{$same->name} Lake View\").");
        }
    }

    /** The company's supplier with this name, kind and place, if there is one. */
    public static function find(string $name, ?string $type, ?string $location, ?int $except = null): ?Supplier
    {
        $location = trim((string) $location);

        return Supplier::query()
            ->whereRaw('lower(trim(name)) = ?', [mb_strtolower(trim($name))])
            ->when($type, fn (Builder $query) => $query->where('type', $type), fn (Builder $query) => $query->whereNull('type'))
            ->when(
                $location !== '',
                fn (Builder $query) => $query->whereRaw('lower(trim(operating_location)) = ?', [mb_strtolower($location)]),
                fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('operating_location')->orWhere('operating_location', '')),
            )
            ->when($except, fn (Builder $query) => $query->whereKeyNot($except))
            ->first();
    }
}
