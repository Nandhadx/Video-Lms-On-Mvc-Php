<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
use App\Controllers\Shared\ManagedUserController;
final class StudentController extends ManagedUserController
{ protected string $role = 'student'; protected string $base = 'admin/students'; protected string $label = 'Students'; }
