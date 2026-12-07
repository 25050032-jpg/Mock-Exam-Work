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
    <header class="topbar">
        <div class="topbar-left">
            <a class="brand-link" href="<?= $authenticated ? 'dashboard.php' : 'login.php' ?>">
                <span class="brand-mark">{ }</span>
                <span>CodeConcepts</span>
            </a>
            <span class="topbar-tagline">Your space to learn Python</span>
        </div>
        <span class="level-pill">Python &middot; beginner</span>
    </header>
    <?php
}

function render_footer(): void
{
    ?>
    <!-- Footer rendered inside workspace/auth shells -->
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
</body>
</html>
    <?php
}

function render_app_sidebar(PDO $pdo, int $userId, string $activeSlug = '', string $activeLevel = ''): void
{
    $stmt = $pdo->prepare("
        SELECT c.slug, c.name, cp.current_level
        FROM concepts c
        LEFT JOIN concept_progress cp
            ON cp.concept_id = c.id AND cp.user_id = :user_id
        ORDER BY c.sort_order ASC, c.id ASC
    ");
    $stmt->execute([':user_id' => $userId]);
    $navConcepts = $stmt->fetchAll();
    ?>
    <aside class="sidebar" aria-label="Workspace navigation">
        <div>
            <div class="sidebar-group-title">Your Space</div>
            <a class="nav-item<?= $activeSlug === '' ? ' active' : '' ?>" href="dashboard.php">Dashboard</a>

            <div class="sidebar-group-title">Your Concepts</div>
            <?php foreach ($navConcepts as $nav): ?>
                <?php
                $slug = (string) $nav['slug'];
                $isActive = ($activeSlug === $slug);
                $icon = ($slug === 'selection') ? '&lt;/&gt;' : '&#9655;';
                ?>
                <a class="nav-item<?= $isActive ? ' active' : '' ?>" href="question.php?concept=<?= urlencode($slug) ?>">
                    <span><?= $icon ?></span>
                    <span><?= e((string) $nav['name']) ?></span>
                </a>
            <?php endforeach; ?>

            <?php if ($activeLevel !== ''): ?>
                <div class="sidebar-group-title">Your Level</div>
                <?php foreach (['Recall', 'Apply', 'Debug'] as $lvl): ?>
                    <div class="nav-item<?= strcasecmp($activeLevel, $lvl) === 0 ? ' active' : '' ?>">
                        <span>&rsaquo;</span>
                        <span><?= e($lvl) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div>
            <a class="sidebar-logout" href="logout.php">&larr; Log out</a>
            <div class="sidebar-footer">One step at a time. Go at your own pace.</div>
        </div>
    </aside>
    <?php
}