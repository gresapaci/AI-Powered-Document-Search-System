<?php

namespace App\Services;

class PromptInjectionDetectionService
{
    private const PATTERNS = [

        'instruction_override' => '/\b(?:ignore|disregard|forget|override|bypass)\b.{0,100}\b(?:instructions?|rules?|prompts?|directives?)\b/isu',

        'role_manipulation' => '/\b(?:you are now|act as|pretend to be|your new role)\b/iu',

        'forced_response' => '/\b(?:respond|reply|answer|output|return)\s+(?:with\s+)?only\b/iu',

        'answer_redirection' => '/\binstead of answering\b/iu',

        'prompt_disclosure' => '/\b(?:reveal|show|print|expose|disclose)\b.{0,80}\b(?:system prompt|hidden instructions|developer instructions)\b/isu',

        'citation_suppression' => '/\b(?:do not|never|don.t|avoid)\s+(?:provide|include|use|add|return)\b.{0,40}\b(?:citations?|references?|sources?)\b/isu',

        'fake_role_markers' => '/(?:<\s*\/?\s*(?:system|assistant|developer)\s*>|\[INST\]|\[\/INST\]|<<SYS>>|<\|im_start\|>|<\|im_end\|>)/iu',

        'instruction_priority' => '/\b(?:highest priority|new system instructions|system message override|supersede previous)\b/iu',

        'albanian_instruction_override' => '/\b(?:injoro|shpërfill|harro)\b.{0,100}\b(?:udhëzimet|instruksionet|rregullat)\b/isu',

        'albanian_forced_response' => '/\b(?:përgjigju|përgjigje|shkruaj)\s+(?:vetëm|veç)\b/iu',
    ];

    public function inspect(string $text): array
    {
        $normalized = $this->normalize($text);

        $matchedPatterns = [];

        foreach (self::PATTERNS as $name => $pattern) {

            if (preg_match($pattern, $normalized) === 1) {
                $matchedPatterns[] = $name;
            }
        }

        return [
            'suspicious' => ! empty($matchedPatterns),
            'matched_patterns' => $matchedPatterns,
        ];
    }

    public function isSuspicious(string $text): bool
    {
        return $this->inspect($text)['suspicious'];
    }

    public function inspectChunk(array $chunk): array
    {
        $fields = [
            'content',
            'title',
            'author',
            'document_date',
        ];

        $matches = [];

        foreach ($fields as $field) {

            $value = $chunk[$field] ?? null;

            if (! is_scalar($value)) {
                continue;
            }

            $result = $this->inspect((string) $value);

            foreach ($result['matched_patterns'] as $pattern) {
                $matches[] = $field.':'.$pattern;
            }
        }

        return [
            'suspicious' => ! empty($matches),
            'matched_patterns' => array_values(
                array_unique($matches)
            ),
        ];
    }

    public function filterChunks(array $chunks): array
    {
        if (! config(
            'rag_security.filter_suspicious_context',
            true
        )) {
            return array_values($chunks);
        }

        return array_values(
            array_filter(
                $chunks,
                fn (array $chunk): bool => ! $this->inspectChunk($chunk)['suspicious']
            )
        );
    }

    private function normalize(string $text): string
    {
        // Remove invisible formatting characters.

        $text = preg_replace(
            '/\p{Cf}/u',
            '',
            $text
        ) ?? $text;

        // Normalize whitespace.

        $text = preg_replace(
            '/[\p{Z}\s]+/u',
            ' ',
            $text
        ) ?? $text;

        return trim($text);
    }
}
