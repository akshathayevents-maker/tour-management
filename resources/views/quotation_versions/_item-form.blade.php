{{-- Fields of one quotation item. Expects $item (null when adding) and $key, which tells the forms on the page apart after an error. --}}
@php
    $failed = old('line_form') === (string) $key;
    $value = fn (string $field, mixed $saved = null) => $failed ? old($field) : $saved;
@endphp
<input type="hidden" name="line_form" value="{{ $key }}">
<label class="bk-label">What is included
    <input name="description" value="{{ $value('description', $item?->description) }}" required maxlength="255" placeholder="e.g. 3 nights at lake resort" class="bk-input" @if (! $item && session('adding_item')) autofocus @endif>
</label>
<label class="bk-label">Type
    <select name="category" class="bk-input">
        <option value="">Not set</option>
        @foreach (\App\Enums\QuotationLineCategory::cases() as $category)
            <option value="{{ $category->value }}" @selected($value('category', $item?->category?->value) === $category->value)>{{ $category->label() }}</option>
        @endforeach
    </select>
</label>
<div class="qt-money">
    <label class="bk-label">Price to customer
        <input type="number" inputmode="decimal" step="0.01" min="0" name="sell_price" value="{{ $value('sell_price', $item?->sell_price) }}" required class="bk-input">
    </label>
    <label class="bk-label">Your cost (optional)
        <input type="number" inputmode="decimal" step="0.01" min="0" name="cost" value="{{ $value('cost', $item?->cost) }}" class="bk-input">
    </label>
</div>
