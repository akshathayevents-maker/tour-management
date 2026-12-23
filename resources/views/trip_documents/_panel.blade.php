{{-- Files kept with the trip: ID proofs, tickets, hotel confirmations. Used on both trip pages. --}}
@php
    $trip->loadMissing('documents.uploader');
    $documents = $trip->documents;
    $uploadFailed = $errors->hasAny(['document', 'kind', 'label']);
    $canEdit = auth()->user()->can('update', $trip);
@endphp

<details class="bk-optional" id="documents" @if ($documents->isNotEmpty() || $uploadFailed) open @endif>
    <summary><b>Documents</b> <span class="bk-pill-tag">Optional</span> <small>{{ $documents->isNotEmpty() ? $documents->count().' '.Str::plural('file', $documents->count()).' kept' : 'ID proofs, tickets, hotel confirmations' }}</small></summary>
<section class="dash-panel is-neutral bk-sec doc-panel" aria-label="Documents">
    @php $keepDays = $trip->company?->document_retention_days; @endphp
    <p class="fm-note doc-private">Only people in your company can open these files. They are stored encrypted{{ $keepDays ? ' and deleted '.$keepDays.' days after the trip ends' : '' }}.</p>

    @if ($documents->isEmpty())
        <p class="dash-none">No files yet.</p>
    @else
        <div class="doc-list">
            @foreach ($documents as $document)
                <div class="doc-row">
                    <a href="{{ route('trip-documents.show', $document) }}" target="_blank" rel="noopener">
                        {{ $document->title() }}
                        <small>{{ collect([$document->label ? $document->kindLabel() : null, $document->original_name, $document->sizeLabel(), $document->created_at->format('j M'), $document->uploader?->name])->filter()->join(' · ') }}</small>
                    </a>
                    @if ($canEdit)
                        <form method="POST" action="{{ route('trip-documents.destroy', $document) }}" data-confirm="Remove {{ $document->title() }}? The file is deleted for good.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="bk-text-btn is-danger">Remove</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if ($canEdit)
        <form method="POST" action="{{ route('trip-documents.store', $trip) }}" enctype="multipart/form-data" class="doc-add">
            @csrf
            <fieldset class="money-how">
                <legend class="bk-label">What is it?</legend>
                @foreach (\App\Models\TripDocument::KINDS as $kind => $kindLabel)
                    <label class="bk-pill"><input type="radio" name="kind" value="{{ $kind }}" required @checked(old('kind', 'id_proof') === $kind)> {{ $kindLabel }}</label>
                @endforeach
            </fieldset>
            <label class="bk-label">File or photo
                <input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,application/pdf,image/*" class="bk-input">
            </label>
            <label class="bk-label">Name (optional)
                <input name="label" value="{{ old('label') }}" maxlength="120" placeholder="e.g. Asha's Aadhaar" class="bk-input">
            </label>
            <button type="submit" class="bk-btn is-main">Add file</button>
            @if ($uploadFailed) <p class="fm-error" role="alert">{{ $errors->first('document') ?: $errors->first('kind') ?: $errors->first('label') }}</p> @endif
            <p class="fm-note">PDF or photo, up to {{ \App\Models\TripDocument::MAX_KB / 1024 }} MB.</p>
        </form>
    @endif
</section>
</details>
