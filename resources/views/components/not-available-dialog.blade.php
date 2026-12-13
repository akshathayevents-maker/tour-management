{{-- One per page. Opened by any [data-na-open] element, see resources/js/suppliers.js. --}}
<dialog class="dash dash-embed bk na-dialog" data-na-dialog aria-labelledby="na-title">
    <section class="dash-panel is-action">
        <header class="panel-head">
            <div class="panel-titles">
                <h3 id="na-title">Mark not available</h3>
                <p data-na-name></p>
            </div>
        </header>
        <form method="POST" class="na-form" data-no-busy data-na-form>
            @csrf
            @include('suppliers._not_available_fields')
            <p class="fm-error" data-na-error role="alert" hidden></p>
            <p class="fm-note">Everyone sees this when they pick a supplier for these dates. They can still book.</p>
            <div class="bk-form-end">
                <button type="submit" class="bk-btn is-main">Mark not available</button>
                <button type="button" class="bk-btn" data-na-close>Close</button>
            </div>
        </form>
    </section>
</dialog>
