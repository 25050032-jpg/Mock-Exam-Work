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
$conceptSlug = $concept ? (string) $concept['slug'] : 'variables';
$lastAttemptId = (int) ($_SESSION['last_feedback_attempt_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Level complete | Codebridge</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header(true); ?>

    <div class="container">
        <div class="page">
            <section class="card center" aria-labelledby="end-h">
                <h1 id="end-h" style="margin-top:0">You've finished this level</h1>
                <p>
                    You have answered every available question in <?= e($conceptName) ?> at the <?= e($level) ?> level.
                    Well done for sticking with it - mistakes are part of learning.
                </p>
                <div class="actions" style="justify-content:center">
                    <?php if ($lastAttemptId > 0): ?>
                        <a class="btn" href="feedback.php?attempt_id=<?= $lastAttemptId ?>">Review my feedback</a>
                    <?php endif; ?>
                    <a class="btn btn-secondary" href="dashboard.php">Back to dashboard</a>
                </div>
            </section>
        </div>
    </div>

    <?php render_footer(); ?>
</body>
</html>
