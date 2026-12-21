<?php

namespace App\Livewire\Docs;

use App\Docs\ImagePlaceholders;
use App\Models\DocUploadRequest;
use App\Tenancy\OrganizationScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A person's upload link from their AI assistant: opened signed in, by the person
 * it was made for, it shows the pages the document's images will fill, how many placeholders wait in each, and takes
 * the Word document (DocumentUploadController, FillDocumentImages). Once used it shows what was filled and what was not.
 * Anyone else, or a link TekStacks did not make, is refused.
 */
#[Layout('layouts::tenant')]
class DocumentUpload extends Component
{
    /** The request's public id; the token stays in the address, never in the page's state. */
    public string $request;

    public function mount(string $token): void
    {
        $request = DocUploadRequest::fromToken($token, auth()->user(), evenExpired: true);
        abort_if($request === null, 403, 'This upload link is for someone else, or is not a link TekStacks made.');

        $this->request = $request->public_id;
    }

    public function render(): View
    {
        $request = DocUploadRequest::withoutGlobalScope(OrganizationScope::class)
            ->where('user_id', auth()->id())->where('public_id', $this->request)->with('pages')->firstOrFail();

        $placed = collect($request->result['resolved'] ?? [])->countBy('page');

        return view('livewire.docs.upload', [
            'upload' => $request,
            'status' => $request->status(),
            'waiting' => $request->pages->mapWithKeys(fn ($page) => [$page->public_id => ImagePlaceholders::count($page->body)]),
            'placed' => $request->pages->mapWithKeys(fn ($page) => [$page->public_id => $placed[$page->public_id] ?? 0]),
            'titles' => $request->pages->pluck('title', 'public_id'),
        ])->title('Upload a document for its images');
    }
}
