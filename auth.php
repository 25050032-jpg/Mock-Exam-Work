<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

function current_username(): string
{
    return isset($_SESSION['username']) ? (string) $_SESSION['username'] : 'student';
}

function require_login(): int
{
    $userId = current_user_id();
    if ($userId === null) {
        redirect('login.php');
    }
    return $userId;
}

function ensure_user_progress_initialized(PDO $pdo, int $userId): void
{
    $sql = "
        INSERT IGNORE INTO concept_progress (user_id, concept_id, current_level, correct_streak, incorrect_streak, streak_reset_at)
        SELECT :user_id, c.id, 'Recall', 0, 0, NOW()
        FROM concepts c
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':user_id' => $userId]);
}

function sign_in_user(PDO $pdo, int $userId, string $username): void
{
    ensure_user_progress_initialized($pdo, $userId);
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['username'] = $username;
}

function concept_slug_for_question(int $questionId, ?PDO $pdo = null, string $fallback = 'variables'): string
{
    $db = $pdo ?? get_db();
    $stmt = $db->prepare("
        SELECT c.slug
        FROM questions q
        INNER JOIN concepts c ON c.id = q.concept_id
        WHERE q.id = :qid
        LIMIT 1
    ");
    $stmt->execute([':qid' => $questionId]);
    $row = $stmt->fetch();

    return ($row && !empty($row['slug'])) ? (string) $row['slug'] : $fallback;
}

function render_header(bool $authenticated, string $activePage = ''): void
{
    ?>
    <header>
        <div class="header-container">
            <a class="logo-group" href="<?= $authenticated ? 'dashboard.php' : 'login.php' ?>">
                <div class="logo">{<span>}</span></div>
                <div class="logo-text">Codebridge</div>
            </a>
            <?php if ($authenticated): ?>
                <nav aria-label="Main">
                    <a href="dashboard.php"<?= $activePage === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
                    <a href="logout.php">Log out</a>
                </nav>
            <?php else: ?>
                <div class="muted-header">Your bridge to text programming</div>
                <div class="help">Need help?</div>
            <?php endif; ?>
        </div>
    </header>
    <?php
}

function render_footer(): void
{
    ?>
    <footer>
        <p>&copy; 2026 Codebridge (CodeConcepts). All rights reserved. | <a href="login.php?tab=signup#privacy">Privacy notice</a></p>
    </footer>
    <?php
}

function render_page_open(string $title, bool $authenticated, string $activePage = ''): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <?php render_header($authenticated, $activePage); ?>
    <?php
}

function render_page_close(): void
{
    ?>
    <?php render_footer(); ?>
</body>
</html>
    <?php
}