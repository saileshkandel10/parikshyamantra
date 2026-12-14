<?php

return [
    // OpenAI-compatible chat completions (OpenAI, OpenRouter, etc.).
    // Without AI_API_KEY the platform runs in clearly-labeled basic mode:
    // rule-based assistant + extractive summarization, never pretending
    // to be an LLM.
    'provider' => env('AI_PROVIDER', 'openai_compatible'),
    'api_key' => env('AI_API_KEY'),
    'base_url' => rtrim((string) env('AI_BASE_URL', 'https://api.openai.com/v1'), '/'),
    'model' => env('AI_MODEL', 'gpt-4o-mini'),
    'timeout' => (int) env('AI_TIMEOUT', 30),
    'max_tokens' => (int) env('AI_MAX_TOKENS', 1200),
    'daily_user_limit' => (int) env('AI_DAILY_USER_LIMIT', 50),
    'disclaimer' => 'AI-generated — verify with official sources; not an official government answer.',
];
