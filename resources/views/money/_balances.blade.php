{{--
    One side of the Money page. Expects $id, $title, $icon, $tone, $rows (paginated: id, name, uses and the column named by $amount),
    $uses (what is counted), $route and $model (the record a row opens), $sort, $key (prefix of the query parameters) and $none. Optional $foot.
--}}
<section class="dash-panel {{ $tone }}" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <x-dash.panel-head :id="$id.'-title'" :icon="$icon" :title="$title"
        :sub="$rows->total() ? 'Showing '.$rows->firstItem().' to '.$rows->lastItem().' of '.number_format($rows->total()) : null">
        @if ($rows->total() > 1)
            <nav class="sort-links" aria-label="Sort {{ $id }}">
                @foreach ([$amount => 'Highest first', 'name' => 'A to Z'] as $value => $label)
                    <a href="{{ request()->fullUrlWithQuery([$key.'_sort' => $value, $key.'_page' => null]) }}#{{ $id }}" @if ($sort === $value) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </x-dash.panel-head>
    <div class="cust-scroll money-list">
        @forelse ($rows as $row)
            <a href="{{ route($route, $model::keyFor($row->id)) }}" class="cust-row">
                <x-avatar :name="$row->name" size="sm" />
                <span class="bk-pay-main">
                    <span class="desk-title">{{ $row->name }}</span>
                    <span class="desk-context">{{ $row->uses }} {{ Str::plural($uses, $row->uses) }}</span>
                </span>
                <b class="bk-amount">{{ number_format($row->{$amount}, 2) }}</b>
            </a>
        @empty
            <p class="dash-none">{{ $none }}</p>
        @endforelse
    </div>
    @if ($rows->hasPages()) <div class="ix-pages">{{ $rows->fragment($id)->onEachSide(1)->links() }}</div> @endif
    @if ($foot ?? null) <p class="money-due-foot">{{ $foot }}</p> @endif
</section>
