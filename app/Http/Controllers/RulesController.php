<?php

namespace App\Http\Controllers;

use App\Services\RulesDocumentService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RulesController extends Controller
{
    public function __construct(private readonly RulesDocumentService $rules) {}

    public function index()
    {
        $documents = $this->rules->all();

        return view('Pages.rules', [
            'documents' => $documents,
            'current' => $documents[0] ?? null,
        ]);
    }

    public function show(string $slug)
    {
        $current = $this->rules->find($slug) ?? abort(404);

        return view('Pages.rules', [
            'documents' => $this->rules->all(),
            'current' => $current,
        ]);
    }

    public function pdf(string $slug): BinaryFileResponse
    {
        $document = $this->rules->find($slug) ?? abort(404);
        $path = $this->rules->pdfPath($document) ?? abort(404);

        return response()->download($path, $document->slug . '.pdf', ['Content-Type' => 'application/pdf']);
    }
}
