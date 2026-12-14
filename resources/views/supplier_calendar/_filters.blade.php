{{-- What the calendar shows. Every submit keeps the open dates and comes back to this spot. --}}
@php
    $keys = ['q', 'supplier_id', 'category', 'booking_status'];
    $kinds = [
        'confirmed' => ['Confirmed bookings', 'is-confirmed'],
        'pending' => ['Not confirmed yet', 'is-pending'],
        'unavailable' => ['Supplier not available', 'is-no'],
        'available' => ['Supplier said free', 'is-free'],
    ];
@endphp
<section id="calendar-filters" class="dash bk cal-filters" aria-label="Filter the calendar">
    <form method="GET" action="{{ route('supplier-calendar') }}#calendar-filters" role="search">
        <input type="hidden" name="view" value="{{ $view }}">
        <input type="hidden" name="date" value="{{ $anchor->toDateString() }}">
        {{-- Sent even when every box is off, so "none" is not read as "never chosen". --}}
        <input type="hidden" name="show[]" value="">

        <div class="ix-tools">
            <label class="bk-label ix-search">Search
                <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" placeholder="Customer, place or supplier" class="bk-input">
            </label>
            <label class="bk-label">Supplier
                <select name="supplier_id" class="bk-input" onchange="this.form.submit()">
                    <option value="">All suppliers</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bk-label">Service
                <select name="category" class="bk-input" onchange="this.form.submit()">
                    <option value="">All services</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->value }}" @selected(request('category') === $category->value)>{{ $category->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="bk-label">Booking
                <select name="booking_status" class="bk-input" onchange="this.form.submit()">
                    <option value="">All but cancelled</option>
                    @foreach ($bookingStatuses as $status)
                        <option value="{{ $status->value }}" @selected(request('booking_status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="ix-tools-end">
                <button type="submit" class="bk-btn is-main">Search</button>
                @if ($filtered)
                    <a href="{{ request()->fullUrlWithQuery(array_fill_keys($keys, null)) }}#calendar-filters" class="bk-btn">Clear all</a>
                @endif
            </div>
        </div>

        <div class="cal-show">
            <fieldset>
                <legend>Show</legend>
                @foreach ($kinds as $key => [$label, $mark])
                    <label class="cal-kind">
                        <input type="checkbox" name="show[]" value="{{ $key }}" onchange="this.form.submit()" @checked(in_array($key, $show, true))>
                        <span class="cal-mark {{ $mark }}" aria-hidden="true"></span>
                        {{ $label }}
                    </label>
                @endforeach
            </fieldset>
            @if ($filtered || $show === [])
                <p class="cal-found" role="status">
                    @if ($show === [])
                        Nothing is ticked, so the calendar is empty.
                    @elseif ($resultCount === 0)
                        Nothing matches on these dates.
                    @else
                        <b>{{ number_format($resultCount) }}</b> {{ Str::plural('match', $resultCount) }}
                    @endif
                </p>
            @endif
        </div>
    </form>
</section>
