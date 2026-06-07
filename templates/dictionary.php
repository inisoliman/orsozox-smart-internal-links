<?php
$pagination = (array) ($dictionary['pagination'] ?? []);
$currentPage = max(1, (int) ($pagination['current_page'] ?? 1));
$lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
$perPage = max(5, (int) ($_GET['per_page'] ?? ($pagination['per_page'] ?? 25)));
$dictionaryBackground = (array) ($dictionaryBackgroundState ?? []);
$dictionaryBackgroundStatusLabels = [
    'idle' => 'لم يبدأ',
    'running' => 'يعمل في الخلفية',
    'paused' => 'متوقف مؤقتا',
    'completed' => 'اكتمل',
    'failed' => 'فشل',
];
$dictionaryBackgroundStatus = (string) ($dictionaryBackground['status'] ?? 'idle');
$dictionaryBackgroundPercent = (int) ($dictionaryBackground['progress_percent'] ?? 0);
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Church Semantic Dictionary</p>
            <h1>القاموس الكنسي الدلالي</h1>
            <p>مصطلحات محمية ومرادفات وعلاقات موضوعية تمنع الربط الضعيف وتحافظ على الدقة اللاهوتية.</p>
        </div>
        <div class="osl-head-actions">
            <span class="osl-badge">Total: <?php echo esc_html((string) ($dictionary['total'] ?? 0)); ?></span>
        </div>
    </div>

    <?php if (isset($actionResult)) : ?>
        <div class="notice <?php echo ($actionResult['ok'] ?? false) ? 'notice-success' : 'notice-warning'; ?>">
            <p><?php echo esc_html((string) (($actionResult['message'] ?? '') ?: wp_json_encode($actionResult['result'] ?? $actionResult, JSON_UNESCAPED_UNICODE))); ?></p>
        </div>
    <?php endif; ?>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>حالة توسيع القاموس الخلفية</h2>
            <span class="osl-badge"><?php echo esc_html($dictionaryBackgroundStatusLabels[$dictionaryBackgroundStatus] ?? $dictionaryBackgroundStatus); ?></span>
        </div>
        <div class="osl-progress">
            <div class="osl-progress-top">
                <strong><?php echo esc_html($dictionaryBackgroundStatusLabels[$dictionaryBackgroundStatus] ?? $dictionaryBackgroundStatus); ?></strong>
                <span><?php echo esc_html((string) $dictionaryBackgroundPercent); ?>%</span>
            </div>
            <div class="osl-progress-track">
                <div class="osl-progress-bar" style="width:<?php echo esc_attr((string) $dictionaryBackgroundPercent); ?>%"></div>
            </div>
            <p class="osl-progress-status">
                <?php
                echo esc_html(
                    'تم تحليل ' . (string) ($dictionaryBackground['processed_items'] ?? 0)
                    . ' عنصر. مصطلحات جديدة: ' . (string) ($dictionaryBackground['created_terms'] ?? 0)
                    . '، محدثة: ' . (string) ($dictionaryBackground['updated_terms'] ?? 0)
                    . '. الصفحة الحالية: ' . (string) ($dictionaryBackground['current_page'] ?? 1)
                    . ' من ' . (string) ($dictionaryBackground['total_pages'] ?? 0)
                );
                ?>
            </p>
            <div class="osl-chip-row osl-progress-meta">
                <span class="osl-chip">Batch: <?php echo esc_html((string) ($dictionaryBackground['batch_size'] ?? 10)); ?></span>
                <span class="osl-chip">مجدول: <?php echo ! empty($dictionaryBackground['is_scheduled']) ? 'نعم' : 'لا'; ?></span>
                <span class="osl-chip">الإجمالي: <?php echo esc_html((string) ($dictionaryBackground['total_items'] ?? 0)); ?></span>
                <?php if (! empty($dictionaryBackground['use_ai_review'])) : ?>
                    <span class="osl-chip">AI Review</span>
                <?php endif; ?>
                <?php if (! empty($dictionaryBackground['last_error'])) : ?>
                    <span class="osl-chip is-danger"><?php echo esc_html((string) $dictionaryBackground['last_error']); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>عمليات القاموس</h2>
            <span class="osl-badge">Safe seed</span>
        </div>
        <form method="post" class="osl-loading-form">
            <?php wp_nonce_field('osl_seed_dictionary_defaults'); ?>
            <?php submit_button('تعبئة القاموس الافتراضي', 'primary', 'osl_seed_dictionary_defaults', false); ?>
        </form>
        <form method="post" class="osl-filter-bar osl-loading-form">
            <?php wp_nonce_field('osl_expand_dictionary_from_site'); ?>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="osl_dictionary_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked($type === 'post'); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>حجم الدفعة
                <input type="number" name="osl_dictionary_expand_limit" min="1" max="50" value="10">
            </label>
            <label>التصنيفات
                <select name="osl_dictionary_categories[]" multiple size="4">
                    <?php foreach ((array) ($categories ?? []) as $category) : ?>
                        <option value="<?php echo esc_attr((string) $category->term_id); ?>"><?php echo esc_html($category->name); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="osl-check">
                <input type="hidden" name="osl_dictionary_ai_review" value="0">
                <input type="checkbox" name="osl_dictionary_ai_review" value="1">
                مراجعة AI اختيارية — أبطأ وقد تسبب انتهاء المهلة
            </label>
            <?php submit_button('بدء توسيع القاموس في الخلفية', 'secondary', 'osl_expand_dictionary_from_site', false); ?>
            <button type="submit" name="osl_pause_dictionary_background" class="button">إيقاف المسح</button>
            <p class="description">ابدأ بدفعة 10 بدون AI على الاستضافة المشتركة، ثم ارفعها تدريجيا إذا ظل الطابور مستقرا.</p>
        </form>
    </section>

    <form method="get" class="osl-filter-bar">
        <input type="hidden" name="page" value="orsozox-smart-links-dictionary">
        <input class="osl-search-input" type="search" name="s" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>" placeholder="بحث في المصطلح أو الفئة">
        <select name="type">
            <option value="">كل الفئات</option>
            <?php foreach (['doctrinal', 'saint', 'feast', 'sacrament', 'liturgical', 'biblical', 'council'] as $type) : ?>
                <option value="<?php echo esc_attr($type); ?>" <?php selected((string) ($_GET['type'] ?? ''), $type); ?>><?php echo esc_html($type); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="sort">
            <option value="priority" <?php selected((string) ($_GET['sort'] ?? 'priority'), 'priority'); ?>>الأولوية</option>
            <option value="term" <?php selected((string) ($_GET['sort'] ?? ''), 'term'); ?>>المصطلح</option>
            <option value="type" <?php selected((string) ($_GET['sort'] ?? ''), 'type'); ?>>الفئة</option>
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

    <?php if (! ($dictionary['ok'] ?? false)) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html((string) ($dictionary['message'] ?? 'تعذر تحميل القاموس من Laravel.')); ?></p></div>
    <?php endif; ?>

    <div class="osl-table-wrap">
        <table class="widefat striped osl-data-table">
            <thead>
                <tr>
                    <th>المصطلح</th>
                    <th>الفئة</th>
                    <th>المرادفات</th>
                    <th>الموضوعات المرتبطة</th>
                    <th>الرابط المفضل</th>
                    <th>الأولوية</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($dictionary['entries'] ?? []) as $entry) : ?>
                    <tr>
                        <td><strong><?php echo esc_html((string) ($entry['term'] ?? '')); ?></strong><small><?php echo esc_html((string) ($entry['normalized_term'] ?? '')); ?></small></td>
                        <td><span class="osl-chip"><?php echo esc_html((string) ($entry['term_type'] ?? '')); ?></span></td>
                        <td><?php echo esc_html(implode('، ', (array) ($entry['synonyms'] ?? []))); ?></td>
                        <td><?php echo esc_html(implode('، ', (array) ($entry['related_topics'] ?? []))); ?></td>
                        <td>
                            <?php if (! empty($entry['preferred_target_url'])) : ?>
                                <a href="<?php echo esc_url((string) $entry['preferred_target_url']); ?>" target="_blank" rel="noopener">فتح</a>
                            <?php else : ?>
                                <span class="osl-muted">لا يوجد</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <meter min="0" max="1" value="<?php echo esc_attr((string) ($entry['priority_boost'] ?? 0)); ?>"></meter>
                            <?php echo esc_html((string) ($entry['priority_boost'] ?? '0')); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (($dictionary['entries'] ?? []) === []) : ?>
                    <tr><td colspan="6"><div class="osl-empty">القاموس فارغ أو لا توجد نتائج مطابقة.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="osl-pagination">
        <span><?php echo esc_html('الصفحة ' . $currentPage . ' من ' . $lastPage . ' - الإجمالي: ' . (string) ($pagination['total'] ?? 0)); ?></span>
        <?php
        $baseArgs = array_filter([
            'page' => 'orsozox-smart-links-dictionary',
            'type' => $_GET['type'] ?? '',
            's' => $_GET['s'] ?? '',
            'sort' => $_GET['sort'] ?? 'priority',
            'direction' => $_GET['direction'] ?? 'desc',
            'per_page' => $perPage,
        ], static fn ($value): bool => $value !== '');
        ?>
        <a class="button <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => max(1, $currentPage - 1)]), admin_url('admin.php'))); ?>">السابق</a>
        <a class="button <?php echo $currentPage >= $lastPage ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => min($lastPage, $currentPage + 1)]), admin_url('admin.php'))); ?>">التالي</a>
    </div>
</div>
