<?php
namespace App\Domain\AI;

use App\Models\AiSetting;

/** Central-admin AI feature toggles + limits, stored in ai_settings. */
class AiSettings
{
    public const FEATURES = ['assistant', 'question_generation', 'explanations', 'summarization', 'planner'];

    public static function get(string $key, $default = null)
    {
        $row = AiSetting::where('key', $key)->first();
        return $row ? json_decode($row->value, true) : $default;
    }

    public static function set(string $key, $value): void
    {
        AiSetting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
    }

    public static function featureEnabled(string $feature): bool
    {
        return (bool) self::get('feature.' . $feature, true);
    }

    public static function dailyLimit(): int
    {
        return max(1, (int) self::get('daily_user_limit', config('ai.daily_user_limit', 50)));
    }
}
