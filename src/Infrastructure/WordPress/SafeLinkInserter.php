<?php

namespace Orsozox\SmartLinks\Infrastructure\WordPress;

class SafeLinkInserter
{
    private const SNAPSHOT_META_KEY = '_osl_link_change_snapshots';

    public function preflight(int $postId, string $anchorText, string $targetUrl): array
    {
        $post = get_post($postId);
        $anchorText = trim($anchorText);
        $targetUrl = esc_url_raw($targetUrl);

        if (! $post || $anchorText === '' || $targetUrl === '') {
            return [
                'ok' => false,
                'safe_to_insert' => false,
                'code' => 'invalid_request',
                'message' => 'طلب إدراج الرابط غير صالح.',
            ];
        }

        $original = (string) $post->post_content;

        if ($this->contentHasTargetUrl($original, $targetUrl)) {
            return [
                'ok' => false,
                'safe_to_insert' => false,
                'code' => 'target_url_exists',
                'message' => 'الرابط الهدف موجود بالفعل داخل هذا المقال.',
            ];
        }

        $inserted = $this->insertFirstSafeOccurrence($original, $anchorText, $targetUrl, 0);

        if ($inserted['changed'] ?? false) {
            return [
                'ok' => true,
                'safe_to_insert' => true,
                'code' => 'safe_anchor_found',
                'message' => 'نص الرابط موجود في مكان آمن وقابل للتطبيق.',
                'matched_anchor' => trim((string) ($inserted['matched_anchor'] ?? $anchorText)),
            ];
        }

        return array_merge([
            'ok' => false,
            'safe_to_insert' => false,
        ], $this->diagnoseAnchorAvailability($original, $anchorText));
    }

    public function apply(int $postId, int $suggestionId, string $anchorText, string $targetUrl): array
    {
        $post = get_post($postId);
        $anchorText = trim($anchorText);
        $targetUrl = esc_url_raw($targetUrl);

        if (! $post || $anchorText === '' || $targetUrl === '') {
            return [
                'ok' => false,
                'code' => 'invalid_request',
                'message' => 'طلب إدراج الرابط غير صالح.',
            ];
        }

        $original = (string) $post->post_content;

        if ($this->contentHasTargetUrl($original, $targetUrl)) {
            return [
                'ok' => false,
                'code' => 'target_url_exists',
                'message' => 'الرابط الهدف موجود بالفعل داخل هذا المقال.',
            ];
        }

        $inserted = $this->insertFirstSafeOccurrence($original, $anchorText, $targetUrl, $suggestionId);

        if (! ($inserted['changed'] ?? false)) {
            return array_merge([
                'ok' => false,
            ], $this->diagnoseAnchorAvailability($original, $anchorText));
        }

        $newContent = (string) $inserted['content'];
        $matchedAnchor = trim((string) ($inserted['matched_anchor'] ?? $anchorText));
        $originalSlug = (string) $post->post_name;
        $updated = wp_update_post([
            'ID' => $postId,
            'post_content' => $newContent,
            'post_name' => $originalSlug,
        ], true);

        if (is_wp_error($updated)) {
            return ['ok' => false, 'message' => $updated->get_error_message()];
        }

        $snapshots = $this->snapshots($postId);
        $snapshots[(string) $suggestionId] = [
            'post_id' => $postId,
            'suggestion_id' => $suggestionId,
            'previous_content' => $original,
            'new_content_hash' => hash('sha256', $newContent),
            'old_content_hash' => hash('sha256', $original),
            'anchor_text' => $matchedAnchor,
            'target_url' => $targetUrl,
            'applied_at' => current_time('mysql'),
        ];
        update_post_meta($postId, self::SNAPSHOT_META_KEY, $snapshots);

        return [
            'ok' => true,
            'message' => 'Link inserted safely.',
            'post_id' => $postId,
            'anchor_text' => $matchedAnchor,
            'target_url' => $targetUrl,
            'old_content_hash' => hash('sha256', $original),
            'new_content_hash' => hash('sha256', $newContent),
        ];
    }

    private function contentHasTargetUrl(string $html, string $targetUrl): bool
    {
        $escaped = esc_url($targetUrl);

        return str_contains($html, 'href="' . $escaped . '"') || str_contains($html, "href='" . $escaped . "'");
    }

    public function rollback(int $postId, int $suggestionId): array
    {
        $post = get_post($postId);

        if (! $post) {
            return ['ok' => false, 'message' => 'WordPress post was not found.'];
        }

        $snapshots = $this->snapshots($postId);
        $snapshot = $snapshots[(string) $suggestionId] ?? null;

        if (! is_array($snapshot) || ! isset($snapshot['previous_content'])) {
            return ['ok' => false, 'message' => 'No local snapshot is available for this link rollback.'];
        }

        $currentHash = hash('sha256', (string) $post->post_content);
        $expectedHash = (string) ($snapshot['new_content_hash'] ?? '');

        if ($expectedHash !== '' && ! hash_equals($expectedHash, $currentHash)) {
            return [
                'ok' => false,
                'message' => 'Rollback blocked because the post content changed after this link was applied.',
                'current_content_hash' => $currentHash,
                'expected_content_hash' => $expectedHash,
            ];
        }

        $updated = wp_update_post([
            'ID' => $postId,
            'post_content' => (string) $snapshot['previous_content'],
            'post_name' => (string) $post->post_name,
        ], true);

        if (is_wp_error($updated)) {
            return ['ok' => false, 'message' => $updated->get_error_message()];
        }

        unset($snapshots[(string) $suggestionId]);
        update_post_meta($postId, self::SNAPSHOT_META_KEY, $snapshots);

        return [
            'ok' => true,
            'message' => 'Link rollback completed safely.',
            'post_id' => $postId,
            'restored_content_hash' => hash('sha256', (string) $snapshot['previous_content']),
        ];
    }

    private function insertFirstSafeOccurrence(string $html, string $anchorText, string $targetUrl, int $suggestionId): array
    {
        $tokens = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (! is_array($tokens)) {
            return ['changed' => false, 'content' => $html];
        }

        $blockedStack = [];
        $changed = false;
        $matchedAnchor = null;

        foreach ($tokens as $index => $token) {
            if ($token === '') {
                continue;
            }

            if (str_starts_with($token, '<')) {
                $this->trackTag($token, $blockedStack);
                continue;
            }

            if ($changed || $blockedStack !== []) {
                continue;
            }

            $matchPosition = $this->findAnchorPosition($token, $anchorText);

            if ($matchPosition === null) {
                continue;
            }

            $before = substr($token, 0, $matchPosition['start']);
            $match = substr($token, $matchPosition['start'], $matchPosition['length']);
            $after = substr($token, $matchPosition['start'] + $matchPosition['length']);
            $link = '<a href="' . esc_url($targetUrl) . '" data-osl-suggestion="' . esc_attr((string) $suggestionId) . '">' . $match . '</a>';
            $tokens[$index] = $before . $link . $after;
            $matchedAnchor = html_entity_decode($match, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $changed = true;
        }

        return [
            'changed' => $changed,
            'content' => implode('', $tokens),
            'matched_anchor' => $matchedAnchor,
        ];
    }

    private function findAnchorPosition(string $text, string $anchorText): ?array
    {
        $position = mb_strpos($text, $anchorText);

        if ($position !== false) {
            $prefix = mb_substr($text, 0, $position);

            return [
                'start' => strlen($prefix),
                'length' => strlen(mb_substr($text, $position, mb_strlen($anchorText))),
            ];
        }

        $pattern = $this->anchorPattern($anchorText);

        if ($pattern === null || ! preg_match($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        return [
            'start' => (int) $matches[1][1],
            'length' => strlen((string) $matches[1][0]),
        ];
    }

    private function diagnoseAnchorAvailability(string $html, string $anchorText): array
    {
        $tokens = preg_split('/(<[^>]+>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (! is_array($tokens)) {
            return [
                'code' => 'content_parse_failed',
                'message' => 'تعذر تحليل محتوى المقال لفحص مكان إدراج الرابط.',
            ];
        }

        $blockedStack = [];
        $foundInsideBlockedArea = false;

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }

            if (str_starts_with($token, '<')) {
                $this->trackTag($token, $blockedStack);
                continue;
            }

            if ($this->findAnchorPosition($token, $anchorText) === null) {
                continue;
            }

            if ($blockedStack === []) {
                return [
                    'code' => 'safe_anchor_changed_before_insert',
                    'message' => 'نص الرابط كان قابلا للتطبيق أثناء الفحص، لكن المحتوى تغير قبل الإدراج. أعد تحميل الصفحة وحاول مرة أخرى.',
                ];
            }

            $foundInsideBlockedArea = true;
        }

        if ($foundInsideBlockedArea) {
            return [
                'code' => 'anchor_inside_protected_html',
                'message' => 'نص الرابط موجود لكنه داخل رابط أو كود أو منطقة محمية، لذلك تم منع الإدراج الآمن.',
            ];
        }

        return [
            'code' => 'anchor_not_found_in_editable_content',
            'message' => 'نص الرابط غير موجود داخل محتوى المقال الأصلي القابل للتعديل. قد يكون ظاهرا من shortcode أو قالب أو إضافة خارجية.',
        ];
    }

    private function anchorPattern(string $anchorText): ?string
    {
        $tokens = $this->normalizedTokens($anchorText);

        if ($tokens === []) {
            return null;
        }

        $tokenPatterns = array_map(fn (string $token): string => $this->flexibleArabicTokenPattern($token), $tokens);
        $separator = '(?:[\s\p{Z}\p{P}\p{S}\x{00A0}]+|&[a-zA-Z0-9#]+;)+';

        return '/(?<![\p{Arabic}\p{N}])(' . implode($separator, $tokenPatterns) . ')(?![\p{Arabic}\p{N}])/u';
    }

    /**
     * @return array<int, string>
     */
    private function normalizedTokens(string $text): array
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = $this->normalizeArabicForMatching($text);
        $tokens = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($tokens, static fn (string $token): bool => mb_strlen($token) > 0));
    }

    private function normalizeArabicForMatching(string $text): string
    {
        $text = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $text) ?? $text;
        $text = str_replace("\u{0640}", '', $text);
        $text = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $text);
        $text = str_replace('ؤ', 'و', $text);
        $text = str_replace('ئ', 'ي', $text);
        $text = str_replace('ى', 'ي', $text);
        $text = str_replace('ة', 'ه', $text);
        $text = preg_replace('/[^\p{Arabic}\p{N}\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function flexibleArabicTokenPattern(string $token): string
    {
        $letters = preg_split('//u', $token, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $pattern = '';
        $marks = '[\x{0610}-\x{061A}\x{0640}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]*';

        foreach ($letters as $letter) {
            $pattern .= match ($letter) {
                'ا' => '[اأإآٱ]',
                'و' => '[وؤ]',
                'ي' => '[ييئى]',
                'ه' => '[هة]',
                default => preg_quote($letter, '/'),
            };
            $pattern .= $marks;
        }

        return $pattern;
    }

    private function trackTag(string $tag, array &$blockedStack): void
    {
        if (preg_match('/^<\s*\/\s*([a-z0-9]+)/i', $tag, $closing)) {
            $name = strtolower($closing[1]);
            $last = array_key_last($blockedStack);

            if ($last !== null && $blockedStack[$last] === $name) {
                array_pop($blockedStack);
            }

            return;
        }

        if (! preg_match('/^<\s*([a-z0-9]+)/i', $tag, $opening)) {
            return;
        }

        $name = strtolower($opening[1]);

        if (in_array($name, ['a', 'script', 'style', 'pre', 'code', 'textarea', 'button'], true) && ! str_ends_with(trim($tag), '/>')) {
            $blockedStack[] = $name;
        }
    }

    private function snapshots(int $postId): array
    {
        $snapshots = get_post_meta($postId, self::SNAPSHOT_META_KEY, true);

        return is_array($snapshots) ? $snapshots : [];
    }
}
