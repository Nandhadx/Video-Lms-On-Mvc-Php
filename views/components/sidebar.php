<?php
$role = auth_user()['role'];
$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$base = trim(BASE_PATH, '/'); if ($base !== '' && str_starts_with($path, $base)) { $path = trim(substr($path, strlen($base)), '/'); }
$icons = [
  'admin/dashboard' => 'layout-dashboard', 'admin/courses' => 'book-open', 'admin/course-categories' => 'folder-tree',
  'admin/instructors' => 'presentation', 'admin/students' => 'users', 'admin/lessons' => 'play-square',
  'admin/questions' => 'circle-help', 'admin/submissions' => 'clipboard-check', 'admin/question-categories' => 'tags', 'admin/lesson-categories' => 'folders',
  'admin/plans' => 'badge-dollar-sign', 'admin/payments' => 'credit-card', 'admin/reports' => 'chart-no-axes-combined',
  'admin/contacts' => 'mail', 'admin/settings' => 'settings', 'admin/security/face-logs' => 'scan-face',
  'instructor/dashboard' => 'layout-dashboard', 'instructor/courses' => 'book-open', 'instructor/students' => 'users',
  'instructor/lessons' => 'play-square', 'instructor/questions' => 'circle-help', 'instructor/submissions' => 'clipboard-check',
  'instructor/security/face-logs' => 'scan-face',
  'admin/profile' => 'user-round', 'instructor/profile' => 'user-round',
];
$groups = match ($role) {
  'admin' => [['Workspace',['Dashboard'=>'admin/dashboard','Courses'=>'admin/courses','Course Categories'=>'admin/course-categories','Lessons'=>'admin/lessons','Questions'=>'admin/questions','Submissions'=>'admin/submissions','Question Categories'=>'admin/question-categories','Lesson Categories'=>'admin/lesson-categories']],['People',['Instructors'=>'admin/instructors','Students'=>'admin/students','Contacts'=>'admin/contacts']],['Business',['Plans'=>'admin/plans','Payments'=>'admin/payments','Reports'=>'admin/reports','Settings'=>'admin/settings']],['Security',['Face Verification Logs'=>'admin/security/face-logs','Security & Face Settings'=>'admin/security/face-settings']]],
  'instructor' => [['Teaching',['Dashboard'=>'instructor/dashboard','Courses'=>'instructor/courses','Students'=>'instructor/students','Lessons'=>'instructor/lessons','Questions'=>'instructor/questions','Submissions'=>'instructor/submissions']],['Security',['Face Verification Logs'=>'instructor/security/face-logs']]],
  default => [],
};
if (in_array($role, ['admin', 'instructor'], true)) {
  $groups[] = ['Account', ['Profile and settings' => "$role/profile"]];
}
$pending = in_array($role, ['admin', 'instructor'], true)
  ? \App\Services\SubmissionService::pendingCount($role === 'instructor' ? (int)auth_user()['id'] : null) : 0;
?>
<nav aria-label="Primary navigation">
<?php foreach ($groups as [$groupName, $items]): ?>
  <div class="sidebar-section small text-uppercase"><?= e($groupName) ?></div>
  <ul class="nav flex-column">
  <?php foreach ($items as $label => $href): $active = $path === $href || str_starts_with($path, $href . '/'); ?>
    <li class="nav-item">
      <a class="nav-link <?= $active ? 'active' : '' ?>" href="<?= e(url($href)) ?>">
        <i class="sidebar-nav-icon" data-lucide="<?= e($icons[$href] ?? 'circle') ?>"></i>
        <span><?= e($label) ?></span>
        <?php if ($label === 'Submissions' && $pending): ?><span class="badge text-bg-warning ms-auto" aria-label="<?= $pending ?> pending review"><?= $pending ?></span><?php endif; ?>
      </a>
    </li>
  <?php endforeach; ?>
  </ul>
<?php endforeach; ?>
</nav>
