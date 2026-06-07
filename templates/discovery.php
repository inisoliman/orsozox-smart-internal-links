<?php
$summary = (array) ($sourcesResult['summary'] ?? []);
$detailsSource = (array) ($details['source'] ?? []);
$detailsSummary = (array) ($details['summary'] ?? []);
$pagination = (array) ($details['pagination'] ?? []);
$currentPage = max(1, (int) ($pagination['current_page'] ?? 1));
$lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
$perPage = max(10, (int) ($_GET['per_page'] ?? ($pagination['per_page'] ?? 25)));
$selectedSourceId = max(0, (int) ($selectedSourceId ?? 0));
$sitemapBackground = (array) ($sitemapBackgroundState ?? []);
$sitemapBackgroundStatusLabels = [
    'idle' => 'لم يبدأ',
    'running' => 'يعمل في الخلفية',
    'paused' => 'متوقف مؤقتا',
    'completed' => 'اكتمل',
    'failed' => 'فشل',
];
$sitemapBackgroundStatus = (string) ($sitemapBackground['status'] ?? 'idle');
$sitemapBackgroundPercent = (int) ($sitemapBackground['progress_percent'] ?? 0);
$sitemapIndexBackground = (array) ($sitemapIndexBackgroundState ?? []);
$sitemapIndexBackgroundStatus = (string) ($sitemapIndexBackground['status'] ?? 'idle');
$sitemapIndexBackgroundPercent = (int) ($sitemapIndexBackground['progress_percent'] ?? 0);
$sourceKinds = [
    'sitemap' => 'Sitemap عام',
    'bible' => 'الكتاب المقدس',
    'forum' => 'المنتدى',
    'synaxarium' => 'السنكسار',
    'katameros' => 'القطمارس',
    'fathers' => 'أقوال الآباء',
    'other' => 'مصدر آخر',
];
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Discovery & Sitemaps</p>
            <h1>اكتشاف روابط الموقع والـ sitemaps</h1>
            <p>إضافة مصادر متعددة وقراءة روابطها على دفعات آمنة، مع تقرير واضح للروابط المكتشفة والمطابقة مع محتوى ووردبريس.</p>
        </div>
        <div class="osl-head-actions">
            <span class="osl-badge">Sources: <?php echo esc_html((string) ($summary['sources'] ?? count((array) $sources))); ?></span>
            <span class="osl-badge">URLs: <?php echo esc_html((string) ($summary['discovered_urls'] ?? 0)); ?></span>
        </div>
    </div>

    <?php if (isset($actionResult)) : ?>
        <div class="notice <?php echo ($actionResult['ok'] ?? false) ? 'notice-success' : 'notice-warning'; ?>">
            <p><?php echo esc_html((string) (($actionResult['message'] ?? '') ?: wp_json_encode($actionResult['result'] ?? $actionResult, JSON_UNESCAPED_UNICODE))); ?></p>
        </div>
    <?php endif; ?>

    <?php if (! ($sourcesResult['ok'] ?? false)) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html((string) ($sourcesResult['message'] ?? 'تعذر تحميل مصادر sitemap من Laravel.')); ?></p></div>
    <?php endif; ?>

    <div class="osl-metric-grid">
        <div class="osl-metric-card"><span>محتوى ووردبريس العام</span><strong><?php echo esc_html((string) ($inventory['total'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>مصادر sitemap</span><strong><?php echo esc_html((string) ($summary['sources'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>روابط مكتشفة</span><strong><?php echo esc_html((string) ($summary['discovered_urls'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>مطابقة مع ووردبريس</span><strong><?php echo esc_html((string) ($summary['matched_urls'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>غير مطابقة</span><strong><?php echo esc_html((string) ($summary['unmatched_urls'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>مفهرسة من sitemap</span><strong><?php echo esc_html((string) ($summary['indexed_urls'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>فاشلة</span><strong><?php echo esc_html((string) ($summary['failed_urls'] ?? 0)); ?></strong></div>
    </div>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>حالة مسح sitemap الخلفي</h2>
            <span class="osl-badge"><?php echo esc_html($sitemapBackgroundStatusLabels[$sitemapBackgroundStatus] ?? $sitemapBackgroundStatus); ?></span>
        </div>
        <div class="osl-progress">
            <div class="osl-progress-top">
                <strong><?php echo esc_html($sitemapBackgroundStatusLabels[$sitemapBackgroundStatus] ?? $sitemapBackgroundStatus); ?></strong>
                <span><?php echo esc_html((string) $sitemapBackgroundPercent); ?>%</span>
            </div>
            <div class="osl-progress-track">
                <div class="osl-progress-bar" style="width:<?php echo esc_attr((string) $sitemapBackgroundPercent); ?>%"></div>
            </div>
            <p class="osl-progress-status">
                <?php
                echo esc_html(
                    'تشغيلات: ' . (string) ($sitemapBackground['runs'] ?? 0)
                    . '، روابط جديدة: ' . (string) ($sitemapBackground['created_urls'] ?? 0)
                    . '، روابط محدثة: ' . (string) ($sitemapBackground['updated_urls'] ?? 0)
                    . '، الإجمالي المحفوظ: ' . (string) ($sitemapBackground['total_discovered_urls'] ?? 0)
                );
                ?>
            </p>
            <div class="osl-chip-row osl-progress-meta">
                <span class="osl-chip">Source ID: <?php echo esc_html((string) ($sitemapBackground['source_id'] ?? 0)); ?></span>
                <span class="osl-chip">Batch: <?php echo esc_html((string) ($sitemapBackground['batch_size'] ?? 200)); ?></span>
                <span class="osl-chip">Child files: <?php echo esc_html((string) ($sitemapBackground['child_limit'] ?? 10)); ?></span>
                <span class="osl-chip">مجدول: <?php echo ! empty($sitemapBackground['is_scheduled']) ? 'نعم' : 'لا'; ?></span>
                <?php if (! empty($sitemapBackground['last_error'])) : ?>
                    <span class="osl-chip is-danger"><?php echo esc_html((string) $sitemapBackground['last_error']); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>حالة فهرسة روابط sitemap غير المطابقة</h2>
            <span class="osl-badge"><?php echo esc_html($sitemapBackgroundStatusLabels[$sitemapIndexBackgroundStatus] ?? $sitemapIndexBackgroundStatus); ?></span>
        </div>
        <div class="osl-progress">
            <div class="osl-progress-top">
                <strong><?php echo esc_html($sitemapBackgroundStatusLabels[$sitemapIndexBackgroundStatus] ?? $sitemapIndexBackgroundStatus); ?></strong>
                <span><?php echo esc_html((string) $sitemapIndexBackgroundPercent); ?>%</span>
            </div>
            <div class="osl-progress-track">
                <div class="osl-progress-bar" style="width:<?php echo esc_attr((string) $sitemapIndexBackgroundPercent); ?>%"></div>
            </div>
            <p class="osl-progress-status">
                <?php
                echo esc_html(
                    'تمت معالجة ' . (string) ($sitemapIndexBackground['processed_urls'] ?? 0)
                    . ' رابط، مفهرس: ' . (string) ($sitemapIndexBackground['indexed_urls'] ?? 0)
                    . '، فاشل: ' . (string) ($sitemapIndexBackground['failed_urls'] ?? 0)
                    . '، متبق غير مطابق: ' . (string) ($sitemapIndexBackground['remaining_unmatched'] ?? 0)
                );
                ?>
            </p>
            <div class="osl-chip-row osl-progress-meta">
                <span class="osl-chip">Source ID: <?php echo esc_html((string) ($sitemapIndexBackground['source_id'] ?? 0)); ?></span>
                <span class="osl-chip">Batch: <?php echo esc_html((string) ($sitemapIndexBackground['batch_size'] ?? 3)); ?></span>
                <span class="osl-chip">مجدول: <?php echo ! empty($sitemapIndexBackground['is_scheduled']) ? 'نعم' : 'لا'; ?></span>
                <span class="osl-chip">HTML فقط</span>
                <span class="osl-chip">Same domain</span>
                <?php if (! empty($sitemapIndexBackground['last_error'])) : ?>
                    <span class="osl-chip is-danger"><?php echo esc_html((string) $sitemapIndexBackground['last_error']); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>جرد أنواع المحتوى داخل ووردبريس</h2>
            <span class="osl-badge">Public post types</span>
        </div>
        <div class="osl-mini-grid">
            <?php foreach ((array) ($inventory['types'] ?? []) as $row) : ?>
                <div><strong><?php echo esc_html((string) ($row['count'] ?? 0)); ?></strong><span><?php echo esc_html((string) ($row['label'] ?? $row['type'] ?? '')); ?></span></div>
            <?php endforeach; ?>
            <?php if (($inventory['types'] ?? []) === []) : ?>
                <div><strong>0</strong><span>لا توجد أنواع محتوى عامة</span></div>
            <?php endif; ?>
        </div>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>إضافة sitemap جديد</h2>
            <span class="osl-badge">Same domain only</span>
        </div>
        <form method="post" class="osl-grid-form osl-loading-form">
            <?php wp_nonce_field('osl_add_sitemap_source'); ?>
            <label>اسم المصدر
                <input type="text" name="osl_sitemap_name" placeholder="مثال: آيات الكتاب المقدس">
            </label>
            <label>نوع المصدر
                <select name="osl_sitemap_kind">
                    <?php foreach ($sourceKinds as $kind => $label) : ?>
                        <option value="<?php echo esc_attr($kind); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>رابط sitemap
                <input type="url" name="osl_sitemap_url" placeholder="https://orsozox.com/sitemap.xml" required>
            </label>
            <?php submit_button('إضافة المصدر', 'primary', 'osl_add_sitemap_source'); ?>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>مصادر sitemap المسجلة</h2>
            <span class="osl-badge">Discovery only</span>
        </div>
        <div class="osl-table-wrap">
            <table class="widefat striped osl-data-table">
                <thead>
                    <tr>
                        <th>المصدر</th>
                        <th>النوع</th>
                        <th>الحالة</th>
                        <th>مكتشفة</th>
                        <th>مطابقة</th>
                        <th>مفهرسة</th>
                        <th>آخر قراءة</th>
                        <th>إجراء</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array) $sources as $source) : ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html((string) ($source['name'] ?? 'Sitemap')); ?></strong>
                                <small><?php echo esc_html((string) ($source['sitemap_url'] ?? '')); ?></small>
                                <?php if (! empty($source['last_error'])) : ?>
                                    <small class="osl-chip is-danger"><?php echo esc_html((string) $source['last_error']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="osl-chip"><?php echo esc_html((string) ($sourceKinds[$source['source_kind'] ?? ''] ?? ($source['source_kind'] ?? 'sitemap'))); ?></span></td>
                            <td><?php echo esc_html((string) ($source['status'] ?? '-')); ?></td>
                            <td><?php echo esc_html((string) ($source['discovered_urls'] ?? 0)); ?></td>
                            <td><?php echo esc_html((string) ($source['matched_urls'] ?? 0)); ?></td>
                            <td><?php echo esc_html((string) ($source['indexed_urls'] ?? 0)); ?></td>
                            <td><?php echo esc_html((string) ($source['last_discovered_at'] ?? '-')); ?></td>
                            <td class="osl-row-actions">
                                <a class="button" href="<?php echo esc_url(add_query_arg(['page' => 'orsozox-smart-links-discovery', 'source_id' => (int) ($source['id'] ?? 0)], admin_url('admin.php'))); ?>">عرض الروابط</a>
                                <form method="post" class="osl-loading-form">
                                    <?php wp_nonce_field('osl_discover_sitemap'); ?>
                                    <input type="hidden" name="osl_sitemap_source_id" value="<?php echo esc_attr((string) ($source['id'] ?? 0)); ?>">
                                    <input type="hidden" name="osl_sitemap_limit" value="200">
                                    <input type="hidden" name="osl_sitemap_child_limit" value="10">
                                    <input type="hidden" name="osl_sitemap_reset" value="1">
                                    <button type="submit" name="osl_start_sitemap_background" class="button button-primary">مسح خلفي من البداية</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if ((array) $sources === []) : ?>
                        <tr><td colspan="8"><div class="osl-empty">لم يتم إضافة أي sitemap بعد.</div></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($selectedSourceId > 0) : ?>
        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>روابط المصدر: <?php echo esc_html((string) ($detailsSource['name'] ?? 'Sitemap')); ?></h2>
                <span class="osl-badge">Total: <?php echo esc_html((string) ($detailsSummary['total'] ?? 0)); ?></span>
                <span class="osl-badge">Unmatched: <?php echo esc_html((string) ($detailsSummary['unmatched'] ?? 0)); ?></span>
                <span class="osl-badge">HTML indexed: <?php echo esc_html((string) ($detailsSummary['indexed_html'] ?? 0)); ?></span>
            </div>
            <form method="post" class="osl-filter-bar osl-loading-form">
                <?php wp_nonce_field('osl_discover_sitemap'); ?>
                <input type="hidden" name="osl_sitemap_source_id" value="<?php echo esc_attr((string) $selectedSourceId); ?>">
                <label>عدد الروابط في كل دفعة
                    <input type="number" name="osl_sitemap_limit" min="1" max="500" value="200">
                </label>
                <label>عدد ملفات sitemap الفرعية في كل تشغيل
                    <input type="number" name="osl_sitemap_child_limit" min="1" max="25" value="10">
                </label>
                <label class="osl-check">
                    <input type="hidden" name="osl_sitemap_reset" value="0">
                    <input type="checkbox" name="osl_sitemap_reset" value="1">
                    البدء من أول sitemap
                </label>
                <?php submit_button('بدء/استكمال المسح الخلفي', 'primary', 'osl_start_sitemap_background', false); ?>
                <button type="submit" name="osl_pause_sitemap_background" class="button">إيقاف المسح</button>
            </form>

            <form method="post" class="osl-filter-bar osl-loading-form">
                <?php wp_nonce_field('osl_index_sitemap_unmatched'); ?>
                <input type="hidden" name="osl_sitemap_source_id" value="<?php echo esc_attr((string) $selectedSourceId); ?>">
                <label>روابط HTML في كل تشغيل
                    <input type="number" name="osl_sitemap_index_limit" min="1" max="5" value="3">
                </label>
                <label class="osl-check">
                    <input type="hidden" name="osl_sitemap_retry_failed" value="0">
                    <input type="checkbox" name="osl_sitemap_retry_failed" value="1">
                    إعادة محاولة الروابط الفاشلة
                </label>
                <?php submit_button('فهرسة الروابط غير المطابقة في الخلفية', 'secondary', 'osl_start_sitemap_index_background', false); ?>
                <button type="submit" name="osl_pause_sitemap_index_background" class="button">إيقاف الفهرسة</button>
            </form>
            <p class="osl-muted">هذه الفهرسة تقرأ فقط روابط sitemap التي لم تطابق مقالا داخل ووردبريس، وتجلب HTML من نفس الدومين على دفعات صغيرة جدا حتى يدخل المحتوى في الفهم الدلالي بدون تعديل المقالات.</p>

            <form method="get" class="osl-filter-bar">
                <input type="hidden" name="page" value="orsozox-smart-links-discovery">
                <input type="hidden" name="source_id" value="<?php echo esc_attr((string) $selectedSourceId); ?>">
                <input class="osl-search-input" type="search" name="s" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>" placeholder="بحث داخل الرابط">
                <select name="status">
                    <option value="">كل الحالات</option>
                    <?php foreach (['discovered', 'matched', 'indexed', 'failed'] as $status) : ?>
                        <option value="<?php echo esc_attr($status); ?>" <?php selected((string) ($_GET['status'] ?? ''), $status); ?>><?php echo esc_html($status); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="match_status">
                    <option value="">كل المطابقات</option>
                    <?php foreach (['matched_wp', 'indexed_html', 'unmatched'] as $matchStatus) : ?>
                        <option value="<?php echo esc_attr($matchStatus); ?>" <?php selected((string) ($_GET['match_status'] ?? ''), $matchStatus); ?>><?php echo esc_html($matchStatus); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="per_page">
                    <?php foreach ([10, 25, 50, 100] as $size) : ?>
                        <option value="<?php echo esc_attr((string) $size); ?>" <?php selected($perPage, $size); ?>><?php echo esc_html((string) $size); ?> / صفحة</option>
                    <?php endforeach; ?>
                </select>
                <button class="button button-primary">تصفية</button>
            </form>

            <?php if (! ($details['ok'] ?? false)) : ?>
                <div class="notice notice-warning"><p><?php echo esc_html((string) ($details['message'] ?? 'تعذر تحميل روابط هذا المصدر.')); ?></p></div>
            <?php endif; ?>

            <div class="osl-table-wrap">
                <table class="widefat striped osl-data-table">
                    <thead>
                        <tr>
                            <th>الرابط</th>
                            <th>الحالة</th>
                            <th>المطابقة</th>
                            <th>نوع المحتوى</th>
                            <th>آخر تعديل</th>
                            <th>خطأ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ((array) ($details['urls'] ?? []) as $url) : ?>
                            <tr>
                                <td><a href="<?php echo esc_url((string) ($url['url'] ?? '')); ?>" target="_blank" rel="noopener"><?php echo esc_html((string) ($url['url'] ?? '')); ?></a></td>
                                <td><span class="osl-chip"><?php echo esc_html((string) ($url['status'] ?? '-')); ?></span></td>
                                <td><?php echo esc_html((string) ($url['match_status'] ?? '-')); ?></td>
                                <td><?php echo esc_html((string) ($url['content_type'] ?? '-')); ?></td>
                                <td><?php echo esc_html((string) ($url['lastmod_at'] ?? '-')); ?></td>
                                <td><?php echo esc_html((string) ($url['error_message'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (($details['urls'] ?? []) === []) : ?>
                            <tr><td colspan="6"><div class="osl-empty">لا توجد روابط محفوظة لهذا المصدر حسب الفلاتر الحالية.</div></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="osl-pagination">
                <span><?php echo esc_html('الصفحة ' . $currentPage . ' من ' . $lastPage . ' - الإجمالي: ' . (string) ($pagination['total'] ?? 0)); ?></span>
                <?php
                $baseArgs = array_filter([
                    'page' => 'orsozox-smart-links-discovery',
                    'source_id' => $selectedSourceId,
                    'status' => $_GET['status'] ?? '',
                    'match_status' => $_GET['match_status'] ?? '',
                    's' => $_GET['s'] ?? '',
                    'per_page' => $perPage,
                ], static fn ($value): bool => $value !== '');
                ?>
                <a class="button <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => max(1, $currentPage - 1)]), admin_url('admin.php'))); ?>">السابق</a>
                <a class="button <?php echo $currentPage >= $lastPage ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => min($lastPage, $currentPage + 1)]), admin_url('admin.php'))); ?>">التالي</a>
            </div>
        </section>
    <?php endif; ?>
</div>
