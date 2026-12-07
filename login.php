<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (current_user_id() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$activeTab = (($_POST['action'] ?? $_GET['tab'] ?? 'login') === 'signup') ? 'signup' : 'login';
$postedUsername = trim((string) ($_POST['username'] ?? ''));
$postedEmail = trim((string) ($_POST['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'login');

    if ($action === 'signup') {
        $activeTab = 'signup';
        $username = $postedUsername;
        $email = $postedEmail;
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || !preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
            $errors[] = 'Username must be 3–30 characters using letters, numbers, or underscores.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        }

        if ($errors === []) {
            try {
                $pdo = get_db();
                $check = $pdo->prepare('SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1');
                $check->execute([':u' => $username, ':e' => $email]);

                if ($check->fetch()) {
                    $errors[] = 'That username or email is already registered.';
                } else {
                    $pdo->beginTransaction();
                    $insert = $pdo->prepare(
                        'INSERT INTO users (username, email, password_hash) VALUES (:u, :e, :h)'
                    );
                    $insert->execute([
                        ':u' => $username,
                        ':e' => $email,
                        ':h' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();
                    sign_in_user($pdo, $newUserId, $username);
                    $pdo->commit();

                    redirect('dashboard.php');
                }
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Unable to create your account right now. Please try again.';
            }
        }
    } else {
        $activeTab = 'login';
        $identifier = $postedUsername;
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $errors[] = 'Please enter both your username and password.';
        } else {
            try {
                $pdo = get_db();
                $stmt = $pdo->prepare(
                    'SELECT id, username, password_hash FROM users WHERE username = :ident_u OR email = :ident_e LIMIT 1'
                );
                $stmt->execute([
                    ':ident_u' => $identifier,
                    ':ident_e' => $identifier,
                ]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, (string) $user['password_hash'])) {
                    sign_in_user($pdo, (int) $user['id'], (string) $user['username']);
                    redirect('dashboard.php');
                }

                $errors[] = 'Invalid username or password.';
            } catch (Throwable $e) {
                $errors[] = 'Unable to sign in right now. Please try again.';
            }
        }
    }
}

render_page_open('CodeConcepts | ' . ($activeTab === 'signup' ? 'Create account' : 'Log in'), false);
?>

<div class="auth-shell">
    <section class="auth-left" aria-label="Introduction">
        <div class="auth-hero">
            <div class="eyebrow">From Blocks to Python</div>
            <h1>A little practice.<br>A clearer path.</h1>
            <p>Build on what you know from Scratch. Learn Python with small questions and explanations that make sense.</p>

            <div class="example-card">
                <div class="example-title">Same idea. A new way to write it.</div>
                <div class="mini-label">Block Thinking</div>
                <div class="block-chip">set score to 10</div>
                <div class="mini-label">Python</div>
                <div class="python-row">
                    <code>score = 10</code>
                    <span class="check-dot" aria-hidden="true">&#10003;</span>
                </div>
            </div>

            <div class="auth-note">
                <span class="check-dot" aria-hidden="true">&#10003;</span>
                <div>
                    <strong>Helpful feedback, not a mark.</strong>
                    Understand the rule, then try again. There&rsquo;s no timer and no rush.
                </div>
            </div>
        </div>

        <div class="auth-footer-caption">One step at a time.</div>
    </section>

    <section class="auth-right" aria-label="Account access">
        <div class="auth-box">
            <div class="eyebrow">Your Learning Space</div>
            <?php if ($activeTab === 'signup'): ?>
                <h2>Start your Python journey</h2>
                <p class="auth-sub">A few details, then one small step at a time.</p>
            <?php else: ?>
                <h2>Welcome back</h2>
                <p class="auth-sub">Pick up where you left off. No catching up needed.</p>
            <?php endif; ?>

            <div class="segmented-tabs" role="tablist">
                <button type="button" id="login-tab" role="tab" aria-selected="<?= $activeTab === 'login' ? 'true' : 'false' ?>" class="seg-btn<?= $activeTab === 'login' ? ' active' : '' ?>" onclick="switchAuthTab('login')">Log In</button>
                <button type="button" id="signup-tab" role="tab" aria-selected="<?= $activeTab === 'signup' ? 'true' : 'false' ?>" class="seg-btn<?= $activeTab === 'signup' ? ' active' : '' ?>" onclick="switchAuthTab('signup')">Create account</button>
            </div>

            <?php if ($errors !== []): ?>
                <div class="form-error-box" role="alert">
                    <?php foreach ($errors as $err): ?>
                        <div><?= e($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div id="login-pane" class="auth-pane<?= $activeTab === 'login' ? ' active' : '' ?>">
                <form action="login.php" method="post" novalidate>
                    <input type="hidden" name="action" value="login">
                    <div class="field-group">
                        <label class="field-label" for="login-username">Username</label>
                        <input class="field-input" type="text" id="login-username" name="username" value="<?= $activeTab === 'login' ? e($postedUsername) : '' ?>" placeholder="Enter your username" autocomplete="username" required>
                        <div class="field-hint">Use your own or the one from your teacher.</div>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="login-password">Password</label>
                        <div class="password-wrap">
                            <input class="field-input" type="password" id="login-password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                            <button type="button" class="pw-toggle" onclick="togglePassword('login-password', this)">Show</button>
                        </div>
                    </div>

                    <a class="inline-link" href="#help">Forgot your password?</a>

                    <button type="submit" class="btn-forest">Log In &rarr;</button>
                </form>

                <div class="auth-meta-footer">
                    First time here? <a href="login.php?tab=signup" onclick="switchAuthTab('signup'); return false;">Create an account</a>
                </div>
                <div class="auth-info-strip" id="help">
                    &#9432; Not sure which username to use? Your teacher can help you get started.
                </div>
            </div>

            <div id="signup-pane" class="auth-pane<?= $activeTab === 'signup' ? ' active' : '' ?>">
                <form action="login.php" method="post" novalidate>
                    <input type="hidden" name="action" value="signup">
                    <div class="field-group">
                        <label class="field-label" for="signup-username">Choose a username</label>
                        <input class="field-input" type="text" id="signup-username" name="username" value="<?= $activeTab === 'signup' ? e($postedUsername) : '' ?>" placeholder="e.g. river_otter" autocomplete="username" required>
                        <div class="field-hint">No need to use your real name.</div>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="signup-email">Email</label>
                        <input class="field-input" type="email" id="signup-email" name="email" value="<?= $activeTab === 'signup' ? e($postedEmail) : '' ?>" placeholder="Enter your email" autocomplete="email" required>
                    </div>

                    <div class="field-group">
                        <label class="field-label" for="signup-password">Password</label>
                        <div class="password-wrap">
                            <input class="field-input" type="password" id="signup-password" name="password" placeholder="Create a password" autocomplete="new-password" required>
                            <button type="button" class="pw-toggle" onclick="togglePassword('signup-password', this)">Show</button>
                        </div>
                        <div class="field-hint">Use at least 8 characters.</div>
                    </div>

                    <button type="submit" class="btn-forest">Create account &rarr;</button>
                </form>

                <div class="auth-info-strip" id="privacy">
                    By creating an account, you agree to our <a href="#privacy">Terms of use</a> and <a href="#privacy">Privacy notice</a>. We only store your username, email, hashed password, and question progress privately.
                </div>
            </div>
        </div>
    </section>
</div>

<script>
function switchAuthTab(tab) {
    var isSignup = (tab === 'signup');
    document.getElementById('login-tab').classList.toggle('active', !isSignup);
    document.getElementById('signup-tab').classList.toggle('active', isSignup);
    document.getElementById('login-pane').classList.toggle('active', !isSignup);
    document.getElementById('signup-pane').classList.toggle('active', isSignup);
}

function togglePassword(inputId, btn) {
    var el = document.getElementById(inputId);
    if (!el) return;
    var show = (el.type === 'password');
    el.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
}
</script>

<?php render_page_close(); ?>