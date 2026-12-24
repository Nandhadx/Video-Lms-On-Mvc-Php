<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
final class LessonCategoryController extends CategoryCrudController
{ protected string $table = 'lesson_categories'; protected string $label = 'Lesson Categories'; protected string $route = 'lesson-categories'; }
