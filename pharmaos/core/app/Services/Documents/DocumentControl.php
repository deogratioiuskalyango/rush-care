<?php

namespace App\Services\Documents;

use App\Domain\Documents\DocumentWorkflow;
use App\Domain\Signing\Meaning;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\ESignature;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Services\Signing\Signer;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DocumentControl
{
    public const DISK = 'local';

    public function __construct(private Signer $signer) {}

    /** @param array{number: string, title: string, type: string} $doc */
    public function create(User $author, array $doc, UploadedFile $file, string $changeSummary, array $dates = [], bool $aiDrafted = false): DocumentVersion
    {
        return DB::transaction(function () use ($author, $doc, $file, $changeSummary, $dates, $aiDrafted) {
            $document = Document::create([...$doc, 'owner_id' => $author->id]);

            return $this->storeVersion($document, $author, $file, $changeSummary, $dates, $aiDrafted);
        });
    }

    public function newVersion(Document $document, User $author, UploadedFile $file, string $changeSummary, array $dates = [], bool $aiDrafted = false): DocumentVersion
    {
        return DB::transaction(function () use ($document, $author, $file, $changeSummary, $dates, $aiDrafted) {
            Document::whereKey($document->id)->lockForUpdate()->first();
            if (! DocumentWorkflow::canStartNewVersion($document->versions()->pluck('status')->all())) {
                throw new DomainException('This document already has a version in draft or review. Finish or reject it first.');
            }

            return $this->storeVersion($document, $author, $file, $changeSummary, $dates, $aiDrafted);
        });
    }

    public function submit(DocumentVersion $version, User $by): DocumentVersion
    {
        if ($version->author_id !== $by->id) {
            throw new DomainException('Only the author can send this version for review.');
        }

        return $this->transition($version, 'in_review', ['submitted_at' => now()]);
    }

    public function approve(DocumentVersion $version, User $approver, string $password, ?string $otp, ?string $comment): DocumentVersion
    {
        return DB::transaction(function () use ($version, $approver, $password, $otp, $comment) {
            $version = DocumentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            $status = DocumentWorkflow::statusOnApproval(
                $version->effective_from ? CarbonImmutable::parse($version->effective_from) : null, CarbonImmutable::today());
            DocumentWorkflow::assertTransition($version->status, $status);
            $this->signer->sign($approver, $version, Meaning::Approved, $password, $otp, $comment,
                ['author' => [$version->author_id]]);
            if ($status === 'effective') {
                $this->supersedePrevious($version);
            }
            $version->update(['status' => $status, 'decided_at' => now()]);

            return $version;
        });
    }

    public function reject(DocumentVersion $version, User $reviewer, string $password, ?string $otp, string $comment): DocumentVersion
    {
        return DB::transaction(function () use ($version, $reviewer, $password, $otp, $comment) {
            $version = DocumentVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();
            DocumentWorkflow::assertTransition($version->status, 'rejected');
            $this->signer->sign($reviewer, $version, Meaning::Rejected, $password, $otp, $comment, ['author' => [$version->author_id]]);
            $version->update(['status' => 'rejected', 'decided_at' => now()]);

            return $version;
        });
    }

    /** Make approved versions whose effective date has come effective. Run daily per organisation. */
    public function activateDue(): int
    {
        $due = DocumentVersion::where('status', 'approved')->whereDate('effective_from', '<=', today())->get();
        foreach ($due as $version) {
            DB::transaction(function () use ($version) {
                $this->supersedePrevious($version);
                $version->update(['status' => 'effective']);
            });
        }

        return $due->count();
    }

    public function acknowledge(DocumentVersion $version, User $user, string $password, ?string $otp): TrainingRecord
    {
        if ($version->status !== 'effective') {
            throw new DomainException('Only the effective version can be acknowledged.');
        }
        if (TrainingRecord::where('document_version_id', $version->id)->where('user_id', $user->id)->exists()) {
            throw new DomainException('You have already acknowledged this version.');
        }

        return DB::transaction(function () use ($version, $user, $password, $otp) {
            $sig = $this->signer->sign($user, $version, Meaning::Acknowledged, $password, $otp);

            return TrainingRecord::create(['document_version_id' => $version->id, 'user_id' => $user->id,
                'signature_id' => $sig->id, 'acknowledged_at' => $sig->signed_at]);
        });
    }

    /** @return Collection<int, ESignature> */
    public function signatures(DocumentVersion $version)
    {
        return ESignature::where('entity_type', 'document_versions')->where('entity_id', $version->id)->orderBy('signed_at')->get();
    }

    private function storeVersion(Document $document, User $author, UploadedFile $file, string $changeSummary, array $dates, bool $aiDrafted): DocumentVersion
    {
        $number = DocumentWorkflow::nextVersionNumber($document->versions()->pluck('version')->all());
        $path = $file->store("documents/{$document->org_id}/{$document->id}/v{$number}", self::DISK);
        if ($path === false) {
            throw new \RuntimeException('Could not store the document file.');
        }

        return DocumentVersion::create([
            'document_id' => $document->id,
            'version' => $number,
            'status' => 'draft',
            'change_summary' => $changeSummary,
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_sha256' => hash_file('sha256', Storage::disk(self::DISK)->path($path)),
            'file_size' => $file->getSize(),
            'author_id' => $author->id,
            'ai_drafted' => $aiDrafted,
            'effective_from' => $dates['effective_from'] ?? null,
            'review_due' => $dates['review_due'] ?? null,
        ]);
    }

    private function transition(DocumentVersion $version, string $to, array $extra = []): DocumentVersion
    {
        DocumentWorkflow::assertTransition($version->status, $to);
        $version->update(['status' => $to, ...$extra]);

        return $version;
    }

    private function supersedePrevious(DocumentVersion $version): void
    {
        DocumentVersion::where('document_id', $version->document_id)->where('status', 'effective')
            ->where('id', '!=', $version->id)->get()->each->update(['status' => 'superseded']);
    }
}
