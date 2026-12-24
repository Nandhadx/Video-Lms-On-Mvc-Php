<?php
declare(strict_types=1);
namespace App\Services\Questions;

interface QuestionTypeInterface
{
    public function slug(): string;
    /** UI capabilities consumed by the form builder (JS) */
    public function capabilities(): array;
    /** @return array{errors:string[],payload:mixed} validates request data without touching the DB */
    public function validate(array $input, array $files, ?array $existing): array;
    /** Persist validated payload. Newly stored files are appended to $newFiles for rollback cleanup; replaced files to $oldFiles. */
    public function save(int $questionId, mixed $payload, array &$newFiles, array &$oldFiles): void;
    /** Full data incl. correct flags, for editing/preview (never sent to students). */
    public function load(int $questionId): array;
    /** Data safe to send to a student: no correctness info. */
    public function publicPayload(int $questionId): array;
    /** Server-side grading. @return array{is_correct:bool,needs_review:bool,score:float} */
    public function grade(int $questionId, array $response): array;
}
