<?php
namespace App\Domain\AI;

use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OpenAI-compatible chat client with usage logging (hash only, never
 * prompt content), per-user daily rate limit and feature toggles.
 * When no API key is configured, configured() is false and callers
 * must use the labeled basic-mode fallbacks.
 */
class AiService
{
    public function configured(): bool
    {
        return trim((string) config('ai.api_key')) !== '';
    }

    public function mode(): string
    {
        return $this->configured() ? 'ai' : 'basic';
    }

    public function modeLabel(): string
    {
        return $this->configured()
            ? 'AI Assistant (' . config('ai.model') . ')'
            : 'Smart Assistant (basic mode — connect AI key for full AI)';
    }

    /** @throws RuntimeException when the daily limit is reached */
    public function assertWithinLimit(User $user, string $feature): void
    {
        if (!AiSettings::featureEnabled($feature)) {
            throw new RuntimeException('This AI feature is disabled by the administrator.');
        }
        $used = AiUsageLog::where('user_id', $user->id)
            ->whereDate('created_at', now()->toDateString())->count();
        if ($used >= AiSettings::dailyLimit()) {
            throw new RuntimeException('Daily AI usage limit reached. Please try again tomorrow.');
        }
    }

    public function log(User $user, string $feature, string $status, int $latencyMs, string $prompt, int $tokens = 0, ?string $error = null): void
    {
        AiUsageLog::create([
            'user_id' => $user->id, 'feature' => $feature,
            'provider' => $this->configured() ? config('ai.provider') : 'local',
            'model' => $this->configured() ? config('ai.model') : null,
            'tokens_estimated' => $tokens, 'status' => $status,
            'latency_ms' => $latencyMs,
            'prompt_hash' => hash('sha256', $prompt),
            'error' => $error ? mb_substr($error, 0, 255) : null,
        ]);
    }

    /**
     * Chat completion. Returns assistant text.
     * @param list<array{role:string,content:string}> $messages
     */
    public function chat(User $user, string $feature, array $messages): string
    {
        $this->assertWithinLimit($user, $feature);
        if (!$this->configured()) {
            throw new RuntimeException('AI is not configured.');
        }
        $promptText = collect($messages)->pluck('content')->implode("\n");
        $start = microtime(true);
        try {
            $response = Http::withToken(config('ai.api_key'))
                ->timeout((int) config('ai.timeout', 30))
                ->acceptJson()
                ->post(config('ai.base_url') . '/chat/completions', [
                    'model' => config('ai.model'),
                    'messages' => $messages,
                    'max_tokens' => (int) config('ai.max_tokens', 1200),
                    'temperature' => 0.4,
                ]);
            $latency = (int) ((microtime(true) - $start) * 1000);
            if (!$response->successful()) {
                $this->log($user, $feature, 'failed', $latency, $promptText, 0, 'HTTP ' . $response->status());
                throw new RuntimeException('AI provider error (HTTP ' . $response->status() . '). Please try again later.');
            }
            $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));
            if ($text === '') {
                $this->log($user, $feature, 'failed', $latency, $promptText, 0, 'Empty response');
                throw new RuntimeException('AI provider returned an empty response.');
            }
            $tokens = (int) data_get($response->json(), 'usage.total_tokens', (int) ceil(mb_strlen($promptText . $text) / 4));
            $this->log($user, $feature, 'success', $latency, $promptText, $tokens);
            return $text;
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->log($user, $feature, 'failed', (int) ((microtime(true) - $start) * 1000), $promptText, 0, $e->getMessage());
            throw new RuntimeException('AI provider is unreachable. Please try again later.');
        }
    }

    /** Log a basic-mode (local) interaction for rate limiting/usage. */
    public function logBasic(User $user, string $feature, string $prompt): void
    {
        $this->assertWithinLimit($user, $feature);
        $this->log($user, $feature, 'success', 0, $prompt, (int) ceil(mb_strlen($prompt) / 4));
    }
}
