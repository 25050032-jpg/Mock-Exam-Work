<?php
declare(strict_types=1);

const LEVELS = ['Recall', 'Apply', 'Debug'];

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
