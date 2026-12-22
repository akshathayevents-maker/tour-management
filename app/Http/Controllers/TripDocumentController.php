<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\TripDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ID proofs, tickets and confirmations kept with a trip. */
class TripDocumentController extends Controller
{
    public function store(Request $request, Trip $trip): RedirectResponse
    {
        $this->authorize('update', $trip);

        $validated = $request->validate([
            'document' => ['required', 'file', 'max:'.TripDocument::MAX_KB, 'mimes:'.implode(',', TripDocument::EXTENSIONS)],
            'kind' => ['required', Rule::in(array_keys(TripDocument::KINDS))],
            'label' => ['nullable', 'string', 'max:120'],
        ], [
            'document.required' => 'Choose a file or take a photo.',
            'document.uploaded' => 'The file is too big to upload. Try a smaller photo or PDF.',
            'document.max' => 'The file is too big. It can be up to '.(TripDocument::MAX_KB / 1024).' MB.',
            'document.mimes' => 'Only PDFs and photos (JPG, PNG, WEBP, HEIC) can be added.',
            'kind.required' => 'Choose what it is.',
        ]);

        if ($trip->documents()->count() >= TripDocument::MAX_PER_TRIP) {
            throw ValidationException::withMessages(['document' => 'A trip can keep up to '.TripDocument::MAX_PER_TRIP.' files. Remove old ones first.']);
        }

        $file = $validated['document'];
        // A random name inside the company's own folder: the original name is only ever shown, never used as a path.
        $path = $file->store("trip-documents/{$trip->company_id}/{$trip->id}", TripDocument::DISK);

        if (! $path) {
            throw ValidationException::withMessages(['document' => 'The file could not be saved. Please try again.']);
        }

        $document = $trip->documents()->create([
            'kind' => $validated['kind'],
            'label' => $validated['label'] ?? null,
            'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255) ?: 'file',
            'path' => $path,
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        // Never log the file name: ID proofs carry people's names and numbers.
        activity()->performedOn($trip)->causedBy($request->user())->log("Document added: {$document->kindLabel()}.");

        return back()->withFragment('documents')->with('status', "{$document->kindLabel()} added.");
    }

    public function show(TripDocument $tripDocument): StreamedResponse
    {
        // A deleted trip takes its files out of reach.
        abort_unless($tripDocument->trip, 404);
        $this->authorize('view', $tripDocument->trip);

        abort_unless(Storage::disk(TripDocument::DISK)->exists($tripDocument->path), 404);

        $inline = $tripDocument->opensInBrowser();

        return Storage::disk(TripDocument::DISK)->response($tripDocument->path, $tripDocument->original_name, [
            'Content-Type' => $inline ? $tripDocument->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $inline ? 'inline' : 'attachment');
    }

    public function destroy(TripDocument $tripDocument): RedirectResponse
    {
        $trip = $tripDocument->trip;
        abort_unless($trip, 404);
        $this->authorize('update', $trip);

        $tripDocument->delete();
        activity()->performedOn($trip)->causedBy(request()->user())->log("Document removed: {$tripDocument->kindLabel()}.");

        return back()->withFragment('documents')->with('status', "{$tripDocument->title()} removed.");
    }
}
