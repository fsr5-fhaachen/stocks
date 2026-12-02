<?php

namespace Modules\Loans\Support;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Loans\Enums\SignatureRole;
use Modules\Loans\Models\Loan;
use Modules\Loans\Models\LoanDocument;
use Modules\Loans\Models\LoanSignature;

/**
 * Signatures sent by the signature field: a png as data uri per role, or "on_paper" when both
 * signed a printout. Images are checked to be a real png of limited size. Every role has one message
 * for a missing signature and all share one for an unreadable image, shown under its signature field.
 */
class SignatureInput
{
    /**
     * Largest image in bytes (a signature is a few kilobytes).
     */
    private const MAX_BYTES = 400_000;

    /**
     * Message for an image that is not a png or too large.
     */
    public const UNREADABLE = 'Die Unterschrift ließ sich nicht lesen. Bitte noch einmal unterschreiben.';

    /**
     * Validation rules for the given roles.
     *
     * @param  list<SignatureRole>  $roles
     * @return array<string, mixed>
     */
    public static function rules(array $roles): array
    {
        $rules = ['on_paper' => ['boolean']];
        foreach ($roles as $role) {
            $rules["signatures.{$role->value}"] = ['required_unless:on_paper,true', 'nullable', 'string', 'starts_with:data:image/png;base64,', 'max:'.(int) (self::MAX_BYTES * 4 / 3 + 30)];
        }

        return $rules;
    }

    /**
     * Validation messages for the rules of the given roles.
     *
     * @param  list<SignatureRole>  $roles
     * @return array<string, string>
     */
    public static function messages(array $roles): array
    {
        $messages = [];
        foreach ($roles as $role) {
            $messages["signatures.{$role->value}.required_unless"] = $role->missingMessage();
            foreach (['string', 'starts_with', 'max'] as $rule) {
                $messages["signatures.{$role->value}.{$rule}"] = self::UNREADABLE;
            }
        }

        return $messages;
    }

    /**
     * Check the signatures of the given roles once more before they are stored: each one is there
     * and a real png.
     *
     * @param  list<SignatureRole>  $roles
     * @param  array<string, string|null>  $signatures  png data uris by role value
     *
     * @throws ValidationException
     */
    public static function ensureSigned(array $roles, array $signatures): void
    {
        $errors = [];
        foreach ($roles as $role) {
            $signature = $signatures[$role->value] ?? null;
            if (! self::isPng($signature)) {
                $errors["signatures.{$role->value}"] = blank($signature) ? $role->missingMessage() : self::UNREADABLE;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Check that a data uri holds a png.
     */
    public static function isPng(?string $dataUri): bool
    {
        $content = base64_decode(substr((string) $dataUri, strlen('data:image/png;base64,')), true);

        return $content !== false && str_starts_with($content, "\x89PNG\r\n\x1a\n");
    }

    /**
     * Store the signatures of a document.
     *
     * @param  array<string, array{name: string, image: string|null, user: User|null}>  $signers  by role value
     */
    public static function store(Loan $loan, LoanDocument $document, array $signers, bool $onPaper, ?string $device): void
    {
        foreach ($signers as $role => $signer) {
            $loan->signatures()->create([
                'loan_document_id' => $document->id,
                'role' => SignatureRole::from($role),
                'name' => $signer['name'],
                'image' => $onPaper ? null : $signer['image'],
                'signed_at' => now(),
                'user_id' => $signer['user']?->id,
                'device' => mb_substr((string) $device, 0, 255),
                'document_hash' => $document->hash,
                'on_paper' => $onPaper,
            ]);
        }
    }

    /**
     * Data of the signatures of a document for pdf and page.
     *
     * @return list<array{role: string, name: string, image: string|null, signed_at: string, on_paper: bool}>
     */
    public static function summaries(LoanDocument $document): array
    {
        return $document->signatures->map(fn (LoanSignature $signature) => [
            'role' => $signature->role->label(),
            'name' => $signature->name,
            'image' => $signature->image,
            'signed_at' => $signature->signed_at->toIso8601String(),
            'on_paper' => $signature->on_paper,
        ])->all();
    }
}
