<?php

namespace App\Http\Controllers;

use App\Models\Trip;
use App\Models\TripDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;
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
        // Encrypted, under a random name inside the company's own folder: the
        // original name is only ever shown, never used as a path.
        $contents = file_get_contents($file->getRealPath());
        $path = $contents === false ? null : TripDocument::storeEncrypted($contents, "trip-documents/{$trip->company_id}/{$trip->id}");

        if (! $path) {
            throw ValidationException::withMessages(['document' => 'The file could not be saved. Please try again.']);
        }

        $document = $trip->documents()->create([
            'kind' => $validated['kind'],
            'label' => $validated['label'] ?? null,
            'original_name' => mb_substr(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', basename($file->getClientOriginalName())), 0, 255) ?: 'file',
            'path' => $path,
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
            'encrypted' => true,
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

        $contents = $tripDocument->contents();
        abort_if($contents === null, 404);

        // Who opened which ID proof is worth knowing; the file name is not logged.
        activity()->performedOn($tripDocument->trip)->causedBy(request()->user())
            ->log("Document opened: {$tripDocument->kindLabel()}.");

        $inline = $tripDocument->opensInBrowser();
        $name = str_replace(['/', '\\'], '_', $tripDocument->original_name);
        $fallback = preg_replace('/[^A-Za-z0-9._ -]/', '_', Str::ascii($name)) ?: 'file';
        $disposition = HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback);

        return response()->stream(function () use ($contents) {
            echo $contents;
        }, 200, [
            'Content-Type' => $inline ? $tripDocument->mime : 'application/octet-stream',
            'Content-Length' => strlen($contents),
            'Content-Disposition' => $disposition,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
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
