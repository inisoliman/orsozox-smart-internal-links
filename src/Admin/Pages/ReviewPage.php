<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\SafeLinkInserter;

class ReviewPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $client = new LaravelApiClient();
        $notice = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_referer('osl_review_action', 'osl_review_nonce')) {
            $action = sanitize_text_field((string) ($_POST['osl_review_action'] ?? ''));

            if ($action === 'bulk_review') {
                $status = sanitize_text_field((string) ($_POST['bulk_status'] ?? 'rejected'));

                if ($status !== 'rejected') {
                    $notice = ['ok' => false, 'message' => 'الاعتماد الجماعي للروابط معطل حتى لا يتم تعديل HTML بكميات كبيرة بدون مراجعة صفية. الرفض الجماعي فقط آمن هنا.'];
                } else {
                    $notice = $client->bulkReviewSuggestions(
                        array_map('absint', (array) ($_POST['suggestion_ids'] ?? [])),
                        $status
                    );
                }
            }

            if ($action === 'single_review') {
                $notice = self::handleSingleReview($client);
            }

            if ($action === 'rollback_link') {
                $notice = self::rollbackLink($client);
            }
        }

        $suggestions = $client->suggestions([
            'status' => sanitize_text_field((string) ($_GET['status'] ?? 'pending')),
            'search' => sanitize_text_field((string) ($_GET['s'] ?? '')),
            'sort' => sanitize_text_field((string) ($_GET['sort'] ?? 'confidence')),
            'direction' => sanitize_text_field((string) ($_GET['direction'] ?? 'desc')),
            'page' => max(1, absint($_GET['paged'] ?? 1)),
            'per_page' => max(5, min(100, absint($_GET['per_page'] ?? 25))),
        ]);
        $suggestions = self::withInsertionPreflight($suggestions);

        include OSL_PLUGIN_DIR . 'templates/review.php';
    }

    private static function handleSingleReview(LaravelApiClient $client): array
    {
        $suggestionId = absint($_POST['suggestion_id'] ?? 0);
        $status = sanitize_text_field((string) ($_POST['review_status'] ?? 'pending'));
        $anchorText = sanitize_text_field((string) ($_POST['anchor_text'] ?? ''));
        $targetUrl = esc_url_raw((string) ($_POST['target_url'] ?? ''));

        if ($status === 'approved') {
            $postId = absint($_POST['external_id'] ?? 0);

            if ($postId > 0) {
                $preflight = (new SafeLinkInserter())->preflight($postId, $anchorText, $targetUrl);

                if (! ($preflight['ok'] ?? false)) {
                    return $preflight;
                }
            }
        }

        $review = $client->reviewSuggestion($suggestionId, $status, $anchorText, $targetUrl);

        if (! ($review['ok'] ?? false) || $status !== 'approved') {
            return $review;
        }

        $postId = absint($review['external_id'] ?? 0);
        $anchorText = sanitize_text_field((string) ($review['anchor_text'] ?? $anchorText));
        $targetUrl = esc_url_raw((string) ($review['target_url'] ?? $targetUrl));

        $insert = (new SafeLinkInserter())->apply($postId, $suggestionId, $anchorText, $targetUrl);

        if (! ($insert['ok'] ?? false)) {
            $client->reviewSuggestion($suggestionId, 'pending');
            return $insert;
        }

        $anchorText = sanitize_text_field((string) ($insert['anchor_text'] ?? $anchorText));
        $applied = $client->markSuggestionApplied(
            $suggestionId,
            $postId,
            $anchorText,
            $targetUrl,
            (string) $insert['old_content_hash'],
            (string) $insert['new_content_hash'],
            'wp_link_' . gmdate('YmdH')
        );

        if (! ($applied['ok'] ?? false)) {
            (new SafeLinkInserter())->rollback($postId, $suggestionId);
            $client->reviewSuggestion($suggestionId, 'pending');
            return $applied;
        }

        return ['ok' => true, 'message' => 'تم قبول الرابط وتطبيقه داخل WordPress مع حفظ snapshot للتراجع.'];
    }

    private static function withInsertionPreflight(array $suggestions): array
    {
        if (! ($suggestions['ok'] ?? false) || ! is_array($suggestions['suggestions'] ?? null)) {
            return $suggestions;
        }

        $inserter = new SafeLinkInserter();

        foreach ($suggestions['suggestions'] as $index => $suggestion) {
            $status = (string) ($suggestion['status'] ?? '');

            if (! in_array($status, ['pending', 'approved'], true)) {
                continue;
            }

            $postId = absint($suggestion['external_id'] ?? 0);
            $anchorText = sanitize_text_field((string) ($suggestion['detected_anchor'] ?? ''));
            $targetUrl = esc_url_raw((string) ($suggestion['suggested_target'] ?? ''));

            if ($postId < 1 || $anchorText === '' || $targetUrl === '') {
                $suggestions['suggestions'][$index]['safe_insert'] = false;
                $suggestions['suggestions'][$index]['safe_insert_code'] = 'invalid_preflight_data';
                $suggestions['suggestions'][$index]['safe_insert_message'] = 'بيانات فحص الإدراج غير مكتملة.';
                continue;
            }

            $preflight = $inserter->preflight($postId, $anchorText, $targetUrl);
            $suggestions['suggestions'][$index]['safe_insert'] = (bool) ($preflight['ok'] ?? false);
            $suggestions['suggestions'][$index]['safe_insert_code'] = (string) ($preflight['code'] ?? '');
            $suggestions['suggestions'][$index]['safe_insert_message'] = (string) ($preflight['message'] ?? '');
            $suggestions['suggestions'][$index]['matched_anchor'] = (string) ($preflight['matched_anchor'] ?? '');
        }

        return $suggestions;
    }

    private static function rollbackLink(LaravelApiClient $client): array
    {
        $suggestionId = absint($_POST['suggestion_id'] ?? 0);
        $postId = absint($_POST['external_id'] ?? 0);

        $rollback = (new SafeLinkInserter())->rollback($postId, $suggestionId);

        if (! ($rollback['ok'] ?? false)) {
            return $rollback;
        }

        $reported = $client->markSuggestionRolledBack(
            $suggestionId,
            $postId,
            (string) $rollback['restored_content_hash']
        );

        return ($reported['ok'] ?? false)
            ? ['ok' => true, 'message' => 'تم التراجع عن الرابط وتحديث Laravel.']
            : $reported;
    }
}
