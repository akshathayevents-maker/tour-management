{{-- Quick add: name, phone and what they are. Everything else can wait. --}}
<dialog id="quick-contact" class="dash ct-dialog" aria-labelledby="quick-contact-title" @if ($errors->any() && old('quick')) data-dialog-auto @endif>
    <form method="POST" action="{{ route('contacts.store') }}" class="ct-quick">
        @csrf
        <input type="hidden" name="quick" value="1">
        <h3 id="quick-contact-title">Add a contact</h3>
        <p class="desk-context">Someone who sends you customers, or could. Add more about them later.</p>
        <label class="bk-label">Name <span class="fm-req" aria-hidden="true">*</span>
            <input name="name" value="{{ old('quick') ? old('name') : '' }}" required maxlength="255" autocomplete="off" autocapitalize="words" class="bk-input" autofocus>
            @if (old('quick')) @error('name') <span class="fm-error">{{ $message }}</span> @enderror @endif
        </label>
        <label class="bk-label">Phone
            <input name="phone" type="tel" inputmode="tel" value="{{ old('quick') ? old('phone') : '' }}" maxlength="30" autocomplete="off" class="bk-input">
        </label>
        <label class="bk-label">Organisation
            <input name="organisation" value="{{ old('quick') ? old('organisation') : '' }}" maxlength="255" autocomplete="off" placeholder="Hotel, agency or company" class="bk-input">
        </label>
        <fieldset class="ct-quick-cats">
            <legend class="bk-label">They are a</legend>
            <div class="fm-chips">
                @foreach (App\Enums\ContactCategory::cases() as $category)
                    <label class="fm-chip"><input type="radio" name="category" value="{{ $category->value }}" required @checked(old('category', 'referral_partner') === $category->value)>{{ $category->label() }}</label>
                @endforeach
            </div>
        </fieldset>
        <div class="ct-quick-acts">
            <button type="button" class="bk-btn" data-dialog-close>Not now</button>
            <button type="submit" class="bk-btn is-main">Add contact</button>
        </div>
        <p class="desk-context">Need the full form? <a href="{{ route('contacts.create') }}" class="bk-text-btn">Add with all details</a></p>
    </form>
</dialog>
