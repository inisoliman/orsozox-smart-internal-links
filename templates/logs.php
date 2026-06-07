<?php
$pagination = (array) ($logs['pagination'] ?? []);
$currentPage = max(1, (int) ($pagination['current_page'] ?? 1));
$lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
$perPage = max(5, (int) ($_GET['per_page'] ?? ($pagination['per_page'] ?? 25)));
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Enterprise Logging</p>
            <h1>السجلات والمراقبة</h1>
            <p>تتبع عمليات AI والطوابير والفهرسة والتحليل والتراجع مع فلاتر قابلة للتوسع.</p>
        </div>
    </div>

    <form method="get" class="osl-filter-bar">
        <input type="hidden" name="page" value="orsozox-smart-links-logs">
        <input class="osl-search-input" type="search" name="s" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>" placeholder="بحث في السجلات">
        <select name="level">
            <?php foreach (['' => 'كل المستويات', 'info' => 'Info', 'warning' => 'Warning', 'error' => 'Error'] as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($_GET['level'] ?? ''), $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="channel">
            <?php foreach (['' => 'كل القنوات', 'api' => 'API', 'queue' => 'Queue', 'semantic' => 'Semantic', 'ai' => 'AI', 'title-seo' => 'Title SEO', 'indexing' => 'Indexing'] as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($_GET['channel'] ?? ''), $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="per_page">
            <?php foreach ([10, 25, 50, 100] as $size) : ?>
                <option value="<?php echo esc_attr((string) $size); ?>" <?php selected($perPage, $size); ?>><?php echo esc_html((string) $size); ?> / صفحة</option>
            <?php endforeach; ?>
        </select>
        <button class="button button-primary">تصفية</button>
    </form>

    <?php if (! ($logs['ok'] ?? false)) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html((string) ($logs['message'] ?? 'تعذر تحميل السجلات من Laravel.')); ?></p></div>
    <?php endif; ?>

    <div class="osl-table-wrap">
        <table class="widefat striped osl-data-table">
            <thead>
                <tr>
                    <th>الوقت</th>
                    <th>المستوى</th>
                    <th>القناة</th>
                    <th>الرسالة</th>
                    <th>المدة</th>
                    <th>السياق</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (($logs['logs'] ?? []) as $log) : ?>
                    <tr>
                        <td><?php echo esc_html((string) ($log['created_at'] ?? '')); ?></td>
                        <td><span class="osl-chip <?php echo ($log['level'] ?? '') === 'error' ? 'is-danger' : ''; ?>"><?php echo esc_html((string) ($log['level'] ?? '')); ?></span></td>
                        <td><?php echo esc_html((string) ($log['channel'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($log['message'] ?? '')); ?></td>
                        <td><?php echo esc_html((string) ($log['duration_ms'] ?? '-')); ?></td>
                        <td><details><summary>عرض</summary><pre class="osl-debug"><?php echo esc_html(wp_json_encode($log['context'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre></details></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (($logs['logs'] ?? []) === []) : ?>
                    <tr><td colspan="6"><div class="osl-empty">لا توجد سجلات مطابقة.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="osl-pagination">
        <span><?php echo esc_html('الصفحة ' . $currentPage . ' من ' . $lastPage . ' - الإجمالي: ' . (string) ($pagination['total'] ?? 0)); ?></span>
        <?php
        $baseArgs = array_filter([
            'page' => 'orsozox-smart-links-logs',
            'level' => $_GET['level'] ?? '',
            'channel' => $_GET['channel'] ?? '',
            's' => $_GET['s'] ?? '',
            'per_page' => $perPage,
        ], static fn ($value): bool => $value !== '');
        ?>
        <a class="button <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => max(1, $currentPage - 1)]), admin_url('admin.php'))); ?>">السابق</a>
        <a class="button <?php echo $currentPage >= $lastPage ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => min($lastPage, $currentPage + 1)]), admin_url('admin.php'))); ?>">التالي</a>
    </div>
</div>
