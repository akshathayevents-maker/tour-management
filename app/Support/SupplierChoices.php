<?php

namespace App\Support;

use App\Enums\QuotationLineCategory;
use App\Enums\SupplierType;
use App\Models\BookingItem;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The suppliers worth offering for one service: a cab offers cab suppliers,
 * a hotel offers hotels, those at the destination first. A cab is often
 * arranged by the hotel itself, so the booking's own hotels come first there.
 */
class SupplierChoices
{
    private const TYPES = [
        'hotel' => [SupplierType::Hotel],
        'transport' => [SupplierType::Transport],
        'activity' => [SupplierType::Activity, SupplierType::Guide],
        'food' => [SupplierType::Hotel, SupplierType::Other],
    ];

    /**
     * @param  Collection<int, Supplier>  $suppliers  every active supplier of the company
     * @param  Collection<int, Supplier>  $bookingHotels  hotels already on this booking
     * @return array<string, Collection<int, Supplier>> group label => suppliers, empty groups left out
     */
    public static function for(BookingItem $item, Collection $suppliers, ?string $destination, Collection $bookingHotels): array
    {
        $types = self::TYPES[$item->category?->value] ?? null;
        $fitting = $types ? $suppliers->filter(fn (Supplier $supplier) => in_array($supplier->type, $types, true)) : $suppliers;
        $noun = self::noun($item->category);

        $groups = [];

        if ($item->category === QuotationLineCategory::Transport && $bookingHotels->isNotEmpty()) {
            $groups['The hotel arranges it'] = $bookingHotels;
            $fitting = $fitting->diff($bookingHotels);
        }

        $here = $fitting->filter(fn (Supplier $supplier) => $supplier->matchesDestination($destination));
        $kind = $types ? ucfirst($noun).' suppliers' : 'Suppliers';
        $groups[$kind.' in '.($destination ?: 'this place')] = $here;
        $groups[$types ? 'Other '.$noun.' suppliers' : 'Other suppliers'] = $fitting->diff($here);

        // Better something than an empty list: nothing of this kind is saved yet.
        if ($fitting->isEmpty() && $types) {
            $groups["No {$noun} suppliers saved. All suppliers"] = $suppliers->diff($bookingHotels);
        }

        // The current one is always there, even if it is of another kind.
        if ($item->supplier && ! collect($groups)->flatten()->contains('id', $item->supplier_id)) {
            $groups = ['Chosen now' => collect([$item->supplier])] + $groups;
        }

        return array_filter($groups, fn (Collection $group) => $group->isNotEmpty());
    }

    public static function noun(?QuotationLineCategory $category): string
    {
        return match ($category) {
            QuotationLineCategory::Transport => 'cab',
            null, QuotationLineCategory::Other, QuotationLineCategory::Package => 'other',
            default => Str::lower($category->label()),
        };
    }
}
