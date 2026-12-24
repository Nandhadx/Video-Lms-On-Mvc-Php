<?php
declare(strict_types=1);
namespace App\Controllers\Instructor;

use App\Controllers\Shared\ManagedUserController;
use Core\Auth;

/** Instructors see students they created/are linked to/who are enrolled in their courses, but can edit only the ones they created. */
final class StudentController extends ManagedUserController
{
    protected string $role = 'student'; protected string $base = 'instructor/students'; protected string $label = 'Students';

    protected function scope(array &$params): ?string
    {
        $me = Auth::id(); array_push($params, $me, $me, $me);
        return "(u.created_by = ? OR EXISTS (SELECT 1 FROM instructor_students s WHERE s.student_id = u.id AND s.instructor_id = ?)
                 OR EXISTS (SELECT 1 FROM course_enrollments e JOIN courses c ON c.id = e.course_id WHERE e.student_id = u.id AND c.instructor_id = ?))";
    }

    protected function canEdit(array $u): bool { return (int)($u['created_by'] ?? 0) === Auth::id(); }
}
