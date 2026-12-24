<?php
declare(strict_types=1);
namespace App\Services;

use Core\Database;

final class StudentPreferences
{
    /** @return array{read_questions_aloud:int,question_popup_sound:int} */
    public static function get(int $studentId): array
    {
        $preferences = Database::fetchOne(
            'SELECT read_questions_aloud, question_popup_sound
             FROM student_learning_preferences WHERE student_id = ?',
            [$studentId]
        );
        if (!$preferences) {
            return ['read_questions_aloud' => 0, 'question_popup_sound' => 0];
        }
        return [
            'read_questions_aloud' => (int)$preferences['read_questions_aloud'],
            'question_popup_sound' => (int)$preferences['question_popup_sound'],
        ];
    }

    /** @param array<string,mixed> $input
     *  @return array{ok:bool,error?:string}
     */
    public static function save(int $studentId, array $input): array
    {
        $readAloud = self::booleanValue($input['read_questions_aloud'] ?? '0');
        $popupSound = self::booleanValue($input['question_popup_sound'] ?? '0');
        if ($readAloud === null || $popupSound === null) {
            return ['ok' => false, 'error' => 'Choose valid question audio settings.'];
        }

        Database::execute(
            'INSERT INTO student_learning_preferences
               (student_id, read_questions_aloud, question_popup_sound)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE
               read_questions_aloud = VALUES(read_questions_aloud),
               question_popup_sound = VALUES(question_popup_sound)',
            [$studentId, $readAloud, $popupSound]
        );

        return ['ok' => true];
    }

    private static function booleanValue(mixed $value): ?int
    {
        if ($value === '0' || $value === 0 || $value === false || $value === null) {
            return 0;
        }
        if ($value === '1' || $value === 1 || $value === true) {
            return 1;
        }
        return null;
    }
}
