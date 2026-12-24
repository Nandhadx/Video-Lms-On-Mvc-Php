<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Controllers\Shared\ManagedUserController;
final class InstructorController extends ManagedUserController
{ protected string $role = 'instructor'; protected string $base = 'admin/instructors'; protected string $label = 'Instructors'; }
