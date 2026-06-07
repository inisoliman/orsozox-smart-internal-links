<?php

namespace Orsozox\SmartLinks\Support;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;

class BackgroundPlanControl
{
    public static function report(
        LaravelApiClient $client,
        string $planType,
        string $name,
        string $externalKey,
        array $state,
        array $overrides = []
    ): array {
        return $client->reportScanPlans([
            self::payload($planType, $name, $externalKey, $state, $overrides),
        ]);
    }

    public static function pauseIfRemoteStopped(
        LaravelApiClient $client,
        string $externalKey,
        array &$state,
        string $optionName
    ): bool {
        $result = $client->scanPlanByExternalKey($externalKey);

        if (! ($result['ok'] ?? false)) {
            return false;
        }

        $plan = (array) ($result['plan'] ?? []);
        $status = (string) ($plan['status'] ?? '');

        if (! in_array($status, ['paused', 'cancelled'], true)) {
            return false;
        }

        $state['status'] = 'paused';
        $state['last_error'] = $status === 'cancelled'
            ? 'تم إيقاف الخطة من لوحة Laravel scan plans.'
            : 'تم إيقاف الخطة مؤقتا من لوحة Laravel scan plans.';
        $state['updated_at'] = current_time('mysql');
        $state['scan_plan_external_key'] = $externalKey;
        $state['scan_plan_remote_status'] = $status;
        update_option($optionName, $state, false);

        return true;
    }

    private static function payload(string $planType, string $name, string $externalKey, array $state, array $overrides): array
    {
        $metrics = array_merge([
            'force_resume' => false,
        ], (array) ($overrides['metrics'] ?? []), [
            'external_key' => $externalKey,
            'reported_from' => 'wordpress',
            'wp_status' => (string) ($state['status'] ?? 'idle'),
            'wp_option_updated_at' => (string) ($state['updated_at'] ?? ''),
            'control_mode' => 'laravel_scan_plan_guard',
        ]);

        return [
            'external_key' => $externalKey,
            'plan_type' => $planType,
            'name' => $name,
            'status' => self::status((string) ($state['status'] ?? 'idle'), (array) ($state['queue_pressure_json'] ?? [])),
            'batch_size' => max(1, (int) ($overrides['batch_size'] ?? $state['batch_size'] ?? 10)),
            'total_items' => max(0, (int) ($overrides['total_items'] ?? $state['total_items'] ?? 0)),
            'discovered_items' => max(0, (int) ($overrides['discovered_items'] ?? self::discoveredItems($state))),
            'sent_items' => max(0, (int) ($overrides['sent_items'] ?? self::sentItems($state))),
            'processed_items' => max(0, (int) ($overrides['processed_items'] ?? self::processedItems($state))),
            'failed_items' => max(0, (int) ($overrides['failed_items'] ?? self::failedItems($state))),
            'current_page' => max(1, (int) ($overrides['current_page'] ?? $state['current_page'] ?? ((int) ($state['runs'] ?? 0) + 1))),
            'total_pages' => max(0, (int) ($overrides['total_pages'] ?? $state['total_pages'] ?? 0)),
            'scope' => (array) ($overrides['scope'] ?? self::scope($state)),
            'metrics' => $metrics,
            'queue_pressure' => (array) ($state['queue_pressure_json'] ?? []),
            'last_error' => (string) ($state['last_error'] ?? ''),
            'started_at' => (string) ($state['started_at'] ?? ''),
            'paused_at' => ((string) ($state['status'] ?? '') === 'paused') ? (string) ($state['updated_at'] ?? '') : '',
            'completed_at' => (string) ($state['completed_at'] ?? ''),
        ];
    }

    private static function status(string $status, array $queuePressure): string
    {
        if ($status === 'idle') {
            return 'draft';
        }

        if ($status === 'running' && $queuePressure !== [] && ! ($queuePressure['ok'] ?? true)) {
            return 'waiting_queue';
        }

        return in_array($status, ['running', 'paused', 'completed', 'failed'], true) ? $status : 'draft';
    }

    private static function discoveredItems(array $state): int
    {
        return (int) ($state['discovered_items'] ?? ((int) ($state['created_urls'] ?? 0) + (int) ($state['updated_urls'] ?? 0)));
    }

    private static function sentItems(array $state): int
    {
        return (int) ($state['sent_items'] ?? $state['queued_items'] ?? 0);
    }

    private static function processedItems(array $state): int
    {
        return (int) ($state['processed_items'] ?? $state['processed_urls'] ?? $state['matched_urls'] ?? 0);
    }

    private static function failedItems(array $state): int
    {
        return (int) ($state['failed_urls'] ?? count((array) ($state['errors'] ?? [])));
    }

    private static function scope(array $state): array
    {
        return array_filter([
            'source_id' => isset($state['source_id']) ? absint($state['source_id']) : null,
            'post_types' => isset($state['post_types']) ? (array) $state['post_types'] : null,
            'category_ids' => isset($state['category_ids']) ? (array) $state['category_ids'] : null,
            'scope' => $state['scope'] ?? null,
            'retry_failed' => isset($state['retry_failed']) ? (bool) $state['retry_failed'] : null,
        ], static fn ($value): bool => $value !== null && $value !== []);
    }
}
