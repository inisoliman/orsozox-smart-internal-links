<?php
$pagination = (array) ($suggestions['pagination'] ?? []);
$summary = (array) ($suggestions['summary'] ?? []);
$currentPage = max(1, (int) ($pagination['current_page'] ?? 1));
$lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
$perPage = max(5, (int) ($_GET['per_page'] ?? ($pagination['per_page'] ?? 25)));
$linkPreflightReasonLabels = [
    'invalid_preflight_data' => 'بيانات الإدراج غير مكتملة',
    'invalid_request' => 'طلب الإدراج غير صالح',
    'target_url_exists' => 'الرابط الهدف موجود بالفعل',
    'content_parse_failed' => 'تعذر تحليل المحتوى',
    'safe_anchor_changed_before_insert' => 'المحتوى تغير قبل الإدراج',
    'anchor_inside_protected_html' => 'النص داخل رابط أو كود أو منطقة محمية',
    'anchor_not_found_in_editable_content' => 'النص غير موجود في محتوى قابل للتعديل',
];
$linkPreflightLabel = static fn (string $reason): string => $linkPreflightReasonLabels[$reason] ?? str_replace('_', ' ', $reason);
$linkPreflightReasonCounts = [];
$linkPreflightChecked = 0;
$linkPreflightBlocked = 0;

foreach ((array) ($suggestions['suggestions'] ?? []) as $preflightSuggestion) {
    if (! array_key_exists('safe_insert', $preflightSuggestion)) {
        continue;
    }

    $linkPreflightChecked++;

    if ($preflightSuggestion['safe_insert'] ?? false) {
        continue;
    }

    $linkPreflightBlocked++;
    $reason = (string) ($preflightSuggestion['safe_insert_code'] ?? 'unknown');
    $linkPreflightReasonCounts[$reason] = (int) ($linkPreflightReasonCounts[$reason] ?? 0) + 1;
}

arsort($linkPreflightReasonCounts);
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Review Workflow</p>
            <h1>مراجعة اقتراحات الروابط</h1>
            <p>مقارنة دلالية قابلة للتصفية والفرز، مع تفسير AI وثقة مرئية وعمليات جماعية آمنة.</p>
        </div>
        <div class="osl-head-actions">
            <span class="osl-badge">Pending: <?php echo esc_html((string) ($summary['pending'] ?? 0)); ?></span>
            <span class="osl-badge">Approved: <?php echo esc_html((string) ($summary['approved'] ?? 0)); ?></span>
            <span class="osl-badge">Stale: <?php echo esc_html((string) ($summary['stale'] ?? 0)); ?></span>
            <span class="osl-badge">Outdated: <?php echo esc_html((string) ($summary['outdated'] ?? 0)); ?></span>
            <span class="osl-badge">Applied: <?php echo esc_html((string) ($summary['applied'] ?? 0)); ?></span>
            <span class="osl-badge">Rejected: <?php echo esc_html((string) ($summary['rejected'] ?? 0)); ?></span>
        </div>
    </div>

    <?php if (is_array($notice)) : ?>
        <div class="notice <?php echo ($notice['ok'] ?? false) ? 'notice-success' : 'notice-warning'; ?>">
            <p><?php echo esc_html((string) ($notice['message'] ?? wp_json_encode($notice, JSON_UNESCAPED_UNICODE))); ?></p>
        </div>
    <?php endif; ?>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>تقرير قابلية تطبيق الروابط</h2>
            <span class="osl-badge">الصفحة الحالية: <?php echo esc_html((string) $linkPreflightChecked); ?> فحص</span>
        </div>
        <div class="osl-chip-row">
            <span class="osl-chip">غير قابل للتطبيق الآن: <?php echo esc_html((string) $linkPreflightBlocked); ?></span>
            <span class="osl-chip">Stale: <?php echo esc_html((string) ($summary['stale'] ?? 0)); ?></span>
            <span class="osl-chip">Outdated: <?php echo esc_html((string) ($summary['outdated'] ?? 0)); ?></span>
        </div>
        <?php if ($linkPreflightReasonCounts !== []) : ?>
            <div class="osl-chip-row osl-progress-meta">
                <?php foreach ($linkPreflightReasonCounts as $reason => $count) : ?>
                    <span class="osl-chip"><?php echo esc_html($linkPreflightLabel((string) $reason) . ': ' . (string) $count); ?></span>
                <?php endforeach; ?>
            </div>
        <?php else : ?>
            <p class="osl-muted">لا توجد أسباب منع ظاهرة في النتائج المعروضة حاليا.</p>
        <?php endif; ?>
    </section>

    <form method="get" class="osl-filter-bar">
        <input type="hidden" name="page" value="orsozox-smart-links-review">
        <input class="osl-search-input" type="search" name="s" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>" placeholder="بحث في anchor أو الهدف أو العلاقة">
        <select name="status">
            <?php foreach (['pending' => 'قيد المراجعة', 'approved' => 'مقبولة', 'stale' => 'تحتاج تحديث', 'outdated' => 'قديمة بعد الفحص', 'applied' => 'مطبقة', 'rolled_back' => 'تم التراجع', 'rejected' => 'مرفوضة', '' => 'كل الحالات'] as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($_GET['status'] ?? 'pending'), $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="sort">
            <option value="confidence" <?php selected((string) ($_GET['sort'] ?? 'confidence'), 'confidence'); ?>>الثقة</option>
            <option value="category" <?php selected((string) ($_GET['sort'] ?? ''), 'category'); ?>>العلاقة</option>
            <option value="anchor" <?php selected((string) ($_GET['sort'] ?? ''), 'anchor'); ?>>Anchor</option>
            <option value="created_at" <?php selected((string) ($_GET['sort'] ?? ''), 'created_at'); ?>>الأحدث</option>
        </select>
        <select name="direction">
            <option value="desc" <?php selected((string) ($_GET['direction'] ?? 'desc'), 'desc'); ?>>تنازلي</option>
            <option value="asc" <?php selected((string) ($_GET['direction'] ?? ''), 'asc'); ?>>تصاعدي</option>
        </select>
        <select name="per_page">
            <?php foreach ([10, 25, 50, 100] as $size) : ?>
                <option value="<?php echo esc_attr((string) $size); ?>" <?php selected($perPage, $size); ?>><?php echo esc_html((string) $size); ?> / صفحة</option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary">تصفية</button>
    </form>

    <?php if (! ($suggestions['ok'] ?? false)) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html($suggestions['message'] ?? 'تعذر تحميل الاقتراحات.'); ?></p></div>
    <?php endif; ?>

    <form id="osl-link-bulk-form" method="post" class="osl-loading-form">
        <?php wp_nonce_field('osl_review_action', 'osl_review_nonce'); ?>
        <input type="hidden" name="osl_review_action" value="bulk_review">
        <div class="osl-bulk-bar">
            <select name="bulk_status">
                <option value="rejected">رفض جماعي</option>
            </select>
            <button class="button">تنفيذ على المحدد</button>
        </div>
    </form>

    <div class="osl-table-wrap">
        <table class="widefat striped osl-data-table">
            <thead>
                <tr>
                    <th><input type="checkbox" data-osl-select=".osl-link-check"></th>
                    <th>المصدر</th>
                    <th>المقارنة</th>
                    <th>الثقة</th>
                    <th>التفسير</th>
                    <th>الإجراء</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($suggestions['suggestions'] ?? []) as $suggestion) : ?>
                    <?php $confidence = (float) ($suggestion['confidence'] ?? 0); ?>
                    <tr>
                        <td><input class="osl-link-check" form="osl-link-bulk-form" type="checkbox" name="suggestion_ids[]" value="<?php echo esc_attr((string) ($suggestion['id'] ?? 0)); ?>"></td>
                        <td>
                            <strong><?php echo esc_html((string) ($suggestion['source_article'] ?? '')); ?></strong>
                            <a href="<?php echo esc_url((string) ($suggestion['source_url'] ?? '')); ?>" target="_blank" rel="noopener">فتح المصدر</a>
                        </td>
                        <td>
                            <div class="osl-compare">
                                <span><?php echo esc_html((string) ($suggestion['detected_anchor'] ?? '')); ?></span>
                                <a href="<?php echo esc_url((string) ($suggestion['suggested_target'] ?? '')); ?>" target="_blank" rel="noopener"><?php echo esc_html((string) ($suggestion['suggested_target'] ?? '')); ?></a>
                            </div>
                            <div class="osl-chip-row">
                                <span class="osl-chip"><?php echo esc_html((string) ($suggestion['suggestion_type'] ?? 'semantic')); ?></span>
                                <span class="osl-chip"><?php echo esc_html((string) ($suggestion['relationship_type'] ?? 'educational')); ?></span>
                                <span class="osl-chip"><?php echo esc_html((string) ($suggestion['status'] ?? 'pending')); ?></span>
                                <?php if (array_key_exists('safe_insert', $suggestion)) : ?>
                                    <span class="osl-chip"><?php echo ($suggestion['safe_insert'] ?? false) ? 'قابل للتطبيق' : 'غير قابل للتطبيق'; ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <meter min="0" max="1" value="<?php echo esc_attr((string) $confidence); ?>"></meter>
                            <strong><?php echo esc_html(number_format($confidence, 2)); ?></strong>
                        </td>
                        <td>
                            <p><?php echo esc_html((string) ($suggestion['semantic_reason'] ?? '')); ?></p>
                            <small><?php echo esc_html((string) ($suggestion['ai_explanation'] ?? '')); ?></small>
                            <?php if (array_key_exists('safe_insert', $suggestion) && ! ($suggestion['safe_insert'] ?? false)) : ?>
                                <small><?php echo esc_html((string) ($suggestion['safe_insert_message'] ?? '')); ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" class="osl-row-actions osl-loading-form">
                                <?php wp_nonce_field('osl_review_action', 'osl_review_nonce'); ?>
                                <input type="hidden" name="osl_review_action" value="single_review">
                                <input type="hidden" name="suggestion_id" value="<?php echo esc_attr((string) ($suggestion['id'] ?? 0)); ?>">
                                <input type="hidden" name="external_id" value="<?php echo esc_attr((string) ($suggestion['external_id'] ?? 0)); ?>">
                                <input type="text" name="anchor_text" value="<?php echo esc_attr((string) ($suggestion['detected_anchor'] ?? '')); ?>">
                                <input type="url" name="target_url" value="<?php echo esc_attr((string) ($suggestion['suggested_target'] ?? '')); ?>">
                                <?php if (($suggestion['status'] ?? '') === 'applied') : ?>
                                    <input type="hidden" name="osl_review_action" value="rollback_link">
                                    <button class="button">تراجع</button>
                                <?php elseif (in_array(($suggestion['status'] ?? ''), ['stale', 'outdated'], true)) : ?>
                                    <span class="osl-badge">بانتظار إعادة الفحص</span>
                                    <button class="button" name="review_status" value="rejected">رفض</button>
                                <?php elseif (array_key_exists('safe_insert', $suggestion) && ! ($suggestion['safe_insert'] ?? false)) : ?>
                                    <span class="osl-badge">غير قابل للتطبيق الآن</span>
                                    <button class="button" name="review_status" value="rejected">رفض</button>
                                <?php else : ?>
                                    <button class="button button-primary" name="review_status" value="approved">قبول وتطبيق</button>
                                    <button class="button" name="review_status" value="rejected">رفض</button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (($suggestions['suggestions'] ?? []) === []) : ?>
                    <tr><td colspan="6"><div class="osl-empty">لا توجد اقتراحات مطابقة للفلاتر الحالية.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="osl-pagination">
        <span><?php echo esc_html('الصفحة ' . $currentPage . ' من ' . $lastPage . ' - الإجمالي: ' . (string) ($pagination['total'] ?? 0)); ?></span>
        <?php
        $baseArgs = array_filter([
            'page' => 'orsozox-smart-links-review',
            'status' => $_GET['status'] ?? 'pending',
            's' => $_GET['s'] ?? '',
            'sort' => $_GET['sort'] ?? 'confidence',
            'direction' => $_GET['direction'] ?? 'desc',
            'per_page' => $perPage,
        ], static fn ($value): bool => $value !== '');
        ?>
        <a class="button <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => max(1, $currentPage - 1)]), admin_url('admin.php'))); ?>">السابق</a>
        <a class="button <?php echo $currentPage >= $lastPage ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => min($lastPage, $currentPage + 1)]), admin_url('admin.php'))); ?>">التالي</a>
    </div>
</div>
