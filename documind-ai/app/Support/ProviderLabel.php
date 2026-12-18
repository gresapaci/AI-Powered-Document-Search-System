<?php

namespace App\Support;

/** Which AI provider answers questions: "gemini" (cloud) or "ollama" (local). */
class ProviderLabel
{
    public static function key(): string
    {
        return config('gemini.provider') === 'gemini' ? 'gemini' : 'ollama';
    }

    public static function label(): string
    {
        return self::key() === 'gemini' ? 'Gemini Cloud' : 'Local Ollama';
    }
}
