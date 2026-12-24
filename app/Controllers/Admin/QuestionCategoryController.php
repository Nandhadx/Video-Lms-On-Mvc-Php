<?php
declare(strict_types=1);
namespace App\Controllers\Admin;
final class QuestionCategoryController extends CategoryCrudController
{ protected string $table = 'question_categories'; protected string $label = 'Question Categories'; protected string $route = 'question-categories'; }
