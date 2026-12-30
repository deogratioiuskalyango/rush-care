<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\TrainingRecord;
use App\Services\Documents\DocumentControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    private const FILE_RULES = ['required', 'file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,odt,txt'];

    public function __construct(private DocumentControl $control) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('documents.read');
        $q = Document::with(['effectiveVersion', 'versions:id,document_id,version,status'])->orderBy('number');
        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }

        return response()->json(['data' => $q->get()]);
    }

    public function show(string $id): JsonResponse
    {
        Gate::authorize('documents.read');
        $doc = Document::with('versions')->findOrFail($id);

        return response()->json(['data' => $doc, 'signatures' => $doc->versions->mapWithKeys(
            fn ($v) => [$v->id => $this->control->signatures($v)])]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('documents.create');
        $data = $request->validate([
            'number' => ['required', 'string', 'max:50', 'regex:/^[A-Z0-9][A-Z0-9\-\.]*$/', Rule::unique('documents')],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Document::TYPES)],
            'file' => self::FILE_RULES,
            ...$this->versionRules(),
        ]);
        $version = $this->control->create($request->user(), $request->only('number', 'title', 'type'), $data['file'],
            $data['change_summary'], $request->only('effective_from', 'review_due'), $request->boolean('ai_drafted'));

        return response()->json(['data' => $version->load('document')], 201);
    }

    public function storeVersion(Request $request, string $id): JsonResponse
    {
        Gate::authorize('documents.create');
        $doc = Document::findOrFail($id);
        $data = $request->validate(['file' => self::FILE_RULES, ...$this->versionRules()]);
        $version = $this->control->newVersion($doc, $request->user(), $data['file'], $data['change_summary'],
            $request->only('effective_from', 'review_due'), $request->boolean('ai_drafted'));

        return response()->json(['data' => $version], 201);
    }

    public function submit(Request $request, string $versionId): JsonResponse
    {
        Gate::authorize('documents.create');

        return response()->json(['data' => $this->control->submit(DocumentVersion::findOrFail($versionId), $request->user())]);
    }

    public function approve(Request $request, string $versionId): JsonResponse
    {
        Gate::authorize('documents.approve');
        $data = $request->validate($this->signatureRules(false));
        $v = $this->control->approve(DocumentVersion::findOrFail($versionId), $request->user(), $data['password'], $data['otp'] ?? null, $data['comment'] ?? null);

        return response()->json(['data' => $v, 'signatures' => $this->control->signatures($v)]);
    }

    public function reject(Request $request, string $versionId): JsonResponse
    {
        Gate::authorize('documents.approve');
        $data = $request->validate($this->signatureRules(true));
        $v = $this->control->reject(DocumentVersion::findOrFail($versionId), $request->user(), $data['password'], $data['otp'] ?? null, $data['comment']);

        return response()->json(['data' => $v, 'signatures' => $this->control->signatures($v)]);
    }

    public function acknowledge(Request $request, string $versionId): JsonResponse
    {
        Gate::authorize('documents.read');
        $data = $request->validate(['password' => ['required', 'string'], 'otp' => ['nullable', 'string']]);
        $record = $this->control->acknowledge(DocumentVersion::findOrFail($versionId), $request->user(), $data['password'], $data['otp'] ?? null);

        return response()->json(['data' => $record], 201);
    }

    public function trainingRecords(string $versionId): JsonResponse
    {
        Gate::authorize('documents.read');
        $v = DocumentVersion::findOrFail($versionId);

        return response()->json(['data' => TrainingRecord::where('document_version_id', $v->id)->orderBy('acknowledged_at')->get()]);
    }

    public function file(string $versionId): StreamedResponse
    {
        Gate::authorize('documents.read');
        $v = DocumentVersion::findOrFail($versionId);

        return Storage::disk(DocumentControl::DISK)->download($v->file_path, $v->file_name, ['X-Content-SHA256' => $v->file_sha256]);
    }

    private function versionRules(): array
    {
        return [
            'change_summary' => ['required', 'string', 'max:2000'],
            'effective_from' => ['nullable', 'date'],
            'review_due' => ['nullable', 'date', 'after:today'],
            'ai_drafted' => ['boolean'],
        ];
    }

    private function signatureRules(bool $commentRequired): array
    {
        return [
            'password' => ['required', 'string'],
            'otp' => ['nullable', 'string'],
            'comment' => [$commentRequired ? 'required' : 'nullable', 'string', 'max:2000'],
        ];
    }
}
