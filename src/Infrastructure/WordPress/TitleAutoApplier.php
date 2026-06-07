<?php

namespace Orsozox\SmartLinks\Infrastructure\WordPress;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;

class TitleAutoApplier
{
    public static function run(): void
    {
        if ((int) get_option('osl_title_auto_mode_enabled', 0) !== 1 || (int) get_option('osl_title_review_required', 1) === 1) {
            return;
        }

        $client = new LaravelApiClient();
        $threshold = (float) get_option('osl_title_auto_confidence_threshold', 0.92);
        $allowedCategories = self::allowedCategories();
        $suggestions = $client->titleSuggestions([
            'status' => 'pending',
            'min_confidence' => $threshold,
        ]);

        if (! ($suggestions['ok'] ?? false)) {
            return;
        }

        $processed = 0;

        foreach ((array) ($suggestions['suggestions'] ?? []) as $suggestion) {
            if ($processed >= 3 || ! self::isSafeSuggestion($suggestion, $threshold, $allowedCategories)) {
                continue;
            }

            if (self::apply($client, $suggestion)) {
                $processed++;
            }
        }
    }

    private static function apply(LaravelApiClient $client, array $suggestion): bool
    {
        $suggestionId = absint($suggestion['id'] ?? 0);
        $postId = absint($suggestion['external_id'] ?? 0);
        $title = sanitize_text_field((string) ($suggestion['suggested_title'] ?? ''));
        $post = $postId > 0 ? get_post($postId) : null;

        if ($suggestionId <= 0 || ! $post || $title === '') {
            return false;
        }

        $review = $client->reviewTitleSuggestion($suggestionId, 'approved', $title);

        if (! ($review['ok'] ?? false)) {
            return false;
        }

        $previousTitle = get_the_title($post);
        $updated = wp_update_post([
            'ID' => $postId,
            'post_title' => $title,
            'post_name' => (string) $post->post_name,
        ], true);

        if (is_wp_error($updated)) {
            return false;
        }

        $applied = $client->markTitleApplied($suggestionId, $previousTitle, $title, $postId, 'wp_auto_title_' . gmdate('YmdH'));

        return (bool) ($applied['ok'] ?? false);
    }

    private static function isSafeSuggestion(array $suggestion, float $threshold, array $allowedCategories): bool
    {
        if ((float) ($suggestion['confidence'] ?? 0) < $threshold) {
            return false;
        }

        if ((array) ($suggestion['safety_flags'] ?? []) !== []) {
            return false;
        }

        if ($allowedCategories === []) {
            return true;
        }

        $categoryPath = (string) ($suggestion['category_path'] ?? '');

        foreach ($allowedCategories as $category) {
            if ($category !== '' && str_contains($categoryPath, $category)) {
                return true;
            }
        }

        return false;
    }

    private static function allowedCategories(): array
    {
        $raw = (string) get_option('osl_title_auto_allowed_categories', '');

        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $raw) ?: [])));
    }
}
