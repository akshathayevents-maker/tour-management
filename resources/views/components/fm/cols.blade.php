{{-- Two columns on laptops, one after the other on smaller screens. A panel marked is-grow takes up the slack;
    is-end moves a panel to the end when there is only one column. --}}
<div class="fm-cols">
    <div class="fm-col">{{ $slot }}</div>
    <div class="fm-col">{{ $side }}</div>
</div>
