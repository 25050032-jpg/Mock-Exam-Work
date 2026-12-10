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
                <span class="brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="8 6 2 12 8 18"></polyline>
                        <polyline points="16 6 22 12 16 18"></polyline>
                        <line x1="14" y1="4" x2="10" y2="20"></line>
                    </svg>
                </span>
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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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

function concept_icon_svg(string $slug): string
{
    if ($slug === 'selection') {
        return '<svg class="nav-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="5" r="2.5"></circle><path d="M12 7.5v4.5"></path><path d="M6 16.5V14a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2.5"></path><rect x="3.5" y="16.5" width="5" height="4" rx="1"></rect><rect x="15.5" y="16.5" width="5" height="4" rx="1"></rect></svg>';
    }

    return '<svg class="nav-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5"></rect><path d="M7.5 10l3 4"></path><path d="M10.5 10l-3 4"></path><line x1="13.5" y1="10.5" x2="17" y2="10.5"></line><line x1="13.5" y1="13.5" x2="17" y2="13.5"></line></svg>';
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

    $levelOrder = ['Recall', 'Apply', 'Debug'];
    $activeLevelIdx = array_search($activeLevel, $levelOrder, true);
    ?>
    <aside class="sidebar" aria-label="Workspace navigation">
        <div class="sidebar-top">
            <div class="sidebar-group-title">Your Space</div>
            <a class="nav-item<?= $activeSlug === '' ? ' active' : '' ?>" href="dashboard.php">
                <svg class="nav-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 10.5L12 3l9 7.5"></path>
                    <path d="M5.5 9.5V20h13V9.5"></path>
                    <path d="M10 20v-5.5h4V20"></path>
                </svg>
                <span>Dashboard</span>
            </a>

            <div class="sidebar-divider"></div>

            <div class="sidebar-group-title">Your Concepts</div>
            <?php foreach ($navConcepts as $nav): ?>
                <?php
                $slug = (string) $nav['slug'];
                $isActive = ($activeSlug === $slug);
                ?>
                <a class="nav-item<?= $isActive ? ' active' : '' ?>" href="question.php?concept=<?= urlencode($slug) ?>">
                    <?= concept_icon_svg($slug) ?>
                    <span><?= e((string) $nav['name']) ?></span>
                </a>
            <?php endforeach; ?>

            <?php if ($activeLevel !== '' && $activeSlug !== ''): ?>
                <div class="sidebar-divider"></div>
                <div class="sidebar-group-title">Your Level</div>
                <div class="level-ladder" role="navigation" aria-label="Switch level">
                    <?php foreach ($levelOrder as $idx => $lvl): ?>
                        <?php
                        $isCurrent = strcasecmp($activeLevel, $lvl) === 0;
                        $isDone = ($activeLevelIdx !== false && $idx < $activeLevelIdx);
                        $dotClass = $isCurrent ? 'current' : ($isDone ? 'done' : 'upcoming');
                        ?>
                        <a class="nav-item level-nav-item<?= $isCurrent ? ' active' : '' ?>"
                           href="question.php?concept=<?= urlencode($activeSlug) ?>&amp;level=<?= urlencode($lvl) ?>"
                           <?= $isCurrent ? 'aria-current="page"' : '' ?>>
                            <span class="ladder-dot <?= $dotClass ?>" aria-hidden="true">
                                <?php if ($isDone): ?>
                                    &#10003;
                                <?php elseif ($isCurrent): ?>
                                    &rsaquo;
                                <?php else: ?>
                                    &middot;
                                <?php endif; ?>
                            </span>
                            <span><?= e($lvl) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="sidebar-bottom">
            <div class="sidebar-footer">One step at a time.<br>Go at your own pace.</div>
            <div class="sidebar-divider"></div>
            <a class="sidebar-logout" href="logout.php">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                    <polyline points="16 17 21 12 16 7"></polyline>
                    <line x1="21" y1="12" x2="9" y2="12"></line>
                </svg>
                <span>Log out</span>
            </a>
        </div>
    </aside>
    <?php
}