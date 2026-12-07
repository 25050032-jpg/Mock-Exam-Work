<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$userId = require_login();
$pdo = get_db();

$slug = trim((string) ($_GET['concept'] ?? 'variables'));
$level = trim((string) ($_GET['level'] ?? 'Recall'));

$stmt = $pdo->prepare("SELECT id, name, slug FROM concepts WHERE slug = :slug LIMIT 1");
$stmt->execute([':slug' => $slug]);
$concept = $stmt->fetch();

$conceptName = $concept ? (string) $concept['name'] : 'this concept';
$attemptCount = 0;

if ($concept) {
    $countStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM answer_attempts
        WHERE user_id = :user_id
          AND concept_id = :concept_id
          AND difficulty = :difficulty
    ");
    $countStmt->execute([
        ':user_id'    => $userId,
        ':concept_id' => (int) $concept['id'],
        ':difficulty' => $level,
    ]);
    $attemptCount = (int) $countStmt->fetchColumn();
}

render_page_open('CodeConcepts | Level complete', true);
?>

<div class="app-shell">
    <?php render_app_sidebar($pdo, $userId, (string) ($concept['slug'] ?? ''), $level); ?>

    <main class="main-area">
        <div class="prompt-card" style="max-width: 620px; margin: 1rem auto; text-align: center;">
            <div class="eyebrow">Level Complete</div>
            <h1 style="margin: 0.25rem 0 0.6rem; font-size: 1.5rem;">You&rsquo;ve finished this level</h1>
            <p class="page-sub" style="margin-bottom: 1.25rem;">
                You have answered every available question in <?= e($conceptName) ?> at the <?= e($level) ?> level.
                Well done for sticking with it &ndash; mistakes are part of learning.
            </p>
            <div style="display:flex; gap:0.75rem; justify-content:center; flex-wrap:wrap;">
                <?php if ($attemptCount > 0 && $concept): ?>
                    <a class="btn-forest btn-forest-sm" href="feedback.php?review=1&amp;concept=<?= urlencode((string) $concept['slug']) ?>&amp;level=<?= urlencode($level) ?>">Review my feedback</a>
                <?php endif; ?>
                <a class="btn-outline-sm" href="dashboard.php">Back to dashboard</a>
            </div>
        </div>
    </main>
</div>

<?php render_page_close(); ?>