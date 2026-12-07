<?php
declare(strict_types=1);

// Level pathway rules shared by dashboard, question, check_answer and feedback.

const LEVELS = ['Recall', 'Apply', 'Debug'];
const STREAK_THRESHOLD = 3;

function level_index(string $level): int
{
    $idx = array_search($level, LEVELS, true);
    return $idx === false ? 0 : (int) $idx;
}

function level_badge_class(string $level): string
{
    return match ($level) {
        'Apply' => 'apply',
        'Debug' => 'debug',
        default => 'recall',
    };
}

function step_done(string $currentLevel, string $stepLevel): bool
{
    return level_index($currentLevel) >= level_index($stepLevel);
}

/**
 * Apply one answer to a concept's progress.
 * 3 right in a row moves up a level, 3 wrong in a row moves down a level;
 * either event resets both streaks and stamps a new streak_reset_at.
 *
 * @return array{level:string, correct_streak:int, incorrect_streak:int, reset_at:string}
 */
function apply_answer_to_progress(
    string $currentLevel,
    int $correctStreak,
    int $incorrectStreak,
    string $resetAt,
    bool $isCorrect
): array {
    if ($isCorrect) {
        $correctStreak++;
        $incorrectStreak = 0;
    } else {
        $incorrectStreak++;
        $correctStreak = 0;
    }

    $newLevel = $currentLevel;
    $idx = level_index($currentLevel);

    if ($correctStreak >= STREAK_THRESHOLD || $incorrectStreak >= STREAK_THRESHOLD) {
        if ($correctStreak >= STREAK_THRESHOLD && $idx < count(LEVELS) - 1) {
            $newLevel = LEVELS[$idx + 1];
        } elseif ($incorrectStreak >= STREAK_THRESHOLD && $idx > 0) {
            $newLevel = LEVELS[$idx - 1];
        }
        $correctStreak = 0;
        $incorrectStreak = 0;
        $resetAt = date('Y-m-d H:i:s');
    }

    return [
        'level'            => $newLevel,
        'correct_streak'   => $correctStreak,
        'incorrect_streak' => $incorrectStreak,
        'reset_at'         => $resetAt,
    ];
}
