<?php
$queue = (array) ($queueStatus['queue'] ?? []);
$background = (array) ($backgroundScanState ?? []);
$scanPlans = (array) ($scanPlans ?? []);
$scanPlanMirror = (array) ($scanPlanMirror ?? []);
$scanPlanRows = (array) ($scanPlans['plans'] ?? []);
$scanPlanTypeLabels = [
    'full_site_scan' => 'مسح الموقع الكامل',
    'sitemap_discovery' => 'مسح sitemap',
    'sitemap_indexing' => 'فهرسة روابط sitemap',
    'seo_titles' => 'عناوين SEO',
    'church_dictionary' => 'القاموس الكنسي',
];
$scanPlanStatusLabels = [
    'draft' => 'لم يبدأ',
    'running' => 'يعمل',
    'waiting_queue' => 'ينتظر الطابور',
    'paused' => 'متوقف مؤقتا',
    'completed' => 'اكتمل',
    'failed' => 'فشل',
    'cancelled' => 'ملغي',
];
$backgroundStatusLabels = [
    'idle' => 'لم يبدأ',
    'running' => 'يعمل في الخلفية',
    'paused' => 'متوقف مؤقتا',
    'completed' => 'اكتمل',
    'failed' => 'فشل',
];
$backgroundStatus = (string) ($background['status'] ?? 'idle');
$backgroundPercent = (int) ($background['progress_percent'] ?? 0);
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Queue Monitoring</p>
            <h1>الطابور والفهرسة الآمنة</h1>
            <p>إرسال المحتوى إلى Laravel على دفعات صغيرة، ثم يكمل كرون Laravel تحليل الطابور وبناء العلاقات الدلالية كل 5 دقائق.</p>
        </div>
        <div class="osl-head-actions">
            <span class="osl-badge">Pending: <?php echo esc_html((string) ($queue['pending_jobs'] ?? 0)); ?></span>
            <span class="osl-badge">Failed: <?php echo esc_html((string) ($queue['failed_jobs'] ?? 0)); ?></span>
        </div>
    </div>

    <?php if (isset($result)) : ?>
        <div class="notice <?php echo ($result['ok'] ?? false) ? 'notice-success' : 'notice-warning'; ?>">
            <p><?php echo esc_html((string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE))); ?></p>
        </div>
    <?php endif; ?>

    <?php if (is_array($scanState)) : ?>
        <div class="notice <?php echo ($scanState['ok'] ?? false) ? 'notice-success' : 'notice-warning'; ?>">
            <p>
                <?php
                echo esc_html(
                    'تم إرسال ' . (string) ($scanState['sent_items'] ?? 0)
                    . ' عنصر داخل ' . (string) ($scanState['sent_batches'] ?? 0)
                    . ' دفعة. الصفحة التالية: ' . (string) ($scanState['next_page'] ?? 1)
                    . ' من ' . (string) ($scanState['total_pages'] ?? 1)
                    . (($scanState['complete'] ?? false) ? ' - اكتمل المسح.' : '')
                );
                ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="osl-metric-grid">
        <div class="osl-metric-card"><span>اتصال الطابور</span><strong><?php echo esc_html((string) ($queue['connection'] ?? '-')); ?></strong></div>
        <div class="osl-metric-card"><span>مهام معلقة</span><strong><?php echo esc_html((string) ($queue['pending_jobs'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>جاهزة للمعالجة</span><strong><?php echo esc_html((string) ($queue['ready_jobs'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>محجوزة الآن</span><strong><?php echo esc_html((string) ($queue['reserved_jobs'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>مؤجلة</span><strong><?php echo esc_html((string) ($queue['delayed_jobs'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>مهام فاشلة</span><strong><?php echo esc_html((string) ($queue['failed_jobs'] ?? 0)); ?></strong></div>
        <div class="osl-metric-card"><span>حد الدورة</span><strong><?php echo esc_html((string) ($queue['max_jobs_per_cycle'] ?? 0)); ?></strong></div>
    </div>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>إيقاف كل عمليات الخلفية</h2>
            <span class="osl-badge">WP-Cron فقط</span>
        </div>
        <p class="osl-muted">يوقف هذا الزر مسح الموقع، مسح sitemap، فهرسة روابط sitemap، معالجة عناوين SEO، وتوسيع القاموس الكنسي في الخلفية. لا يحذف البيانات أو الاقتراحات، وبعده يمكنك بدء أي مسار من جديد من صفحته.</p>
        <form method="post" class="osl-loading-form">
            <?php wp_nonce_field('osl_send_index_batch'); ?>
            <button type="submit" name="osl_pause_all_background_workflows" class="button" onclick="return confirm('سيتم إيقاف كل عمليات الخلفية المجدولة داخل WordPress فقط، بدون حذف البيانات. هل تريد المتابعة؟');">إيقاف كل عمليات الخلفية</button>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>خطط الخلفية الموحدة في Laravel</h2>
            <span class="osl-badge"><?php echo ($scanPlanMirror['ok'] ?? false) ? 'متزامنة' : 'تعذر التزامن'; ?></span>
        </div>
        <p class="osl-muted">هذه لوحة مراقبة مركزية تحفظ حالة مسح الموقع وsitemap وفهرسة روابطه والعناوين والقاموس داخل Laravel. لا تستبدل WP-Cron الحالي، لكنها تجعل التقدم محفوظا وواضحا من جهة Laravel.</p>
        <?php if ($scanPlans['ok'] ?? false) : ?>
            <?php if ($scanPlanRows !== []) : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th>الخطة</th>
                            <th>الحالة</th>
                            <th>التقدم</th>
                            <th>العناصر</th>
                            <th>آخر تحديث</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($scanPlanRows as $plan) : ?>
                            <?php
                            $plan = (array) $plan;
                            $planType = (string) ($plan['plan_type'] ?? '');
                            $planStatus = (string) ($plan['status'] ?? '');
                            $percent = (int) ($plan['progress_percent'] ?? 0);
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html((string) ($plan['name'] ?? $scanPlanTypeLabels[$planType] ?? $planType)); ?></strong>
                                    <br><small class="osl-muted"><?php echo esc_html($scanPlanTypeLabels[$planType] ?? $planType); ?></small>
                                </td>
                                <td><?php echo esc_html($scanPlanStatusLabels[$planStatus] ?? $planStatus); ?></td>
                                <td>
                                    <meter min="0" max="100" value="<?php echo esc_attr((string) $percent); ?>"></meter>
                                    <strong><?php echo esc_html((string) $percent); ?>%</strong>
                                    <br><small><?php echo esc_html('صفحة ' . (string) ($plan['current_page'] ?? 1) . ' من ' . (string) ($plan['total_pages'] ?? 0)); ?></small>
                                </td>
                                <td>
                                    <span class="osl-chip">الإجمالي: <?php echo esc_html((string) ($plan['total_items'] ?? 0)); ?></span>
                                    <span class="osl-chip">أرسل/عولج: <?php echo esc_html((string) max((int) ($plan['sent_items'] ?? 0), (int) ($plan['processed_items'] ?? 0), (int) ($plan['discovered_items'] ?? 0))); ?></span>
                                    <?php if (! empty($plan['last_error'])) : ?>
                                        <br><span class="osl-chip is-danger"><?php echo esc_html((string) $plan['last_error']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($plan['updated_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else : ?>
                <p class="osl-muted">لا توجد خطط محفوظة بعد. ستظهر هنا بعد بدء أي مسار خلفي أو عند أول تزامن ناجح.</p>
            <?php endif; ?>
        <?php else : ?>
            <p class="osl-muted"><?php echo esc_html((string) ($scanPlans['message'] ?? 'تعذر تحميل خطط الخلفية من Laravel حاليا.')); ?></p>
        <?php endif; ?>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>حالة المسح الخلفي الكامل</h2>
            <span class="osl-badge" id="osl-background-scan-status"><?php echo esc_html($backgroundStatusLabels[$backgroundStatus] ?? $backgroundStatus); ?></span>
        </div>
        <div id="osl-background-scan-card" class="osl-progress" data-osl-background-scan>
            <div class="osl-progress-top">
                <strong id="osl-background-scan-title"><?php echo esc_html($backgroundStatusLabels[$backgroundStatus] ?? $backgroundStatus); ?></strong>
                <span id="osl-background-scan-percent"><?php echo esc_html((string) $backgroundPercent); ?>%</span>
            </div>
            <div class="osl-progress-track">
                <div id="osl-background-scan-bar" class="osl-progress-bar" style="width:<?php echo esc_attr((string) $backgroundPercent); ?>%"></div>
            </div>
            <p id="osl-background-scan-details" class="osl-progress-status">
                <?php
                echo esc_html(
                    'تم إرسال ' . (string) ($background['sent_items'] ?? 0)
                    . ' عنصر داخل ' . (string) ($background['sent_batches'] ?? 0)
                    . ' دفعة. الصفحة الحالية: ' . (string) ($background['current_page'] ?? 1)
                    . ' من ' . (string) ($background['total_pages'] ?? 0)
                );
                ?>
            </p>
            <div class="osl-chip-row osl-progress-meta">
                <span class="osl-chip">Batch: <?php echo esc_html((string) ($background['batch_size'] ?? 10)); ?></span>
                <span class="osl-chip">مجدول: <?php echo ! empty($background['is_scheduled']) ? 'نعم' : 'لا'; ?></span>
                <?php if (! empty($background['queue_pressure_json']['pending_jobs'])) : ?>
                    <span class="osl-chip">ضغط الطابور: <?php echo esc_html((string) $background['queue_pressure_json']['pending_jobs']); ?></span>
                <?php endif; ?>
                <?php if (! empty($background['last_error'])) : ?>
                    <span class="osl-chip is-danger"><?php echo esc_html((string) $background['last_error']); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>إرسال دفعة فهرسة واحدة</h2>
            <span class="osl-badge">Batch safe</span>
        </div>
        <form method="post" class="osl-grid-form osl-loading-form">
            <?php wp_nonce_field('osl_send_index_batch'); ?>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="osl_index_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, (array) ($selectedPostTypes ?? ['post']), true)); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>عدد العناصر في الدفعة
                <input type="number" id="osl_index_batch_size" name="osl_index_batch_size" min="1" max="100" value="<?php echo esc_attr((string) ($requestedBatchSize ?? 10)); ?>">
            </label>
            <label>التصنيفات
                <select name="osl_index_categories[]" multiple size="8">
                    <?php foreach ((array) $categories as $category) : ?>
                        <option value="<?php echo esc_attr((string) $category->term_id); ?>" <?php selected(in_array((int) $category->term_id, (array) ($selectedCategoryIds ?? []), true)); ?>>
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php submit_button('إرسال الدفعة إلى Laravel', 'primary', 'osl_send_index_batch'); ?>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>مسح كامل في الخلفية</h2>
            <span class="osl-badge">Background WP-Cron</span>
        </div>
        <p class="osl-muted">هذا هو المسار الإنتاجي: يبدأ بضغطة واحدة ويستمر عبر WP-Cron حتى لو أغلقت صفحة الإدارة.</p>
        <form method="post" class="osl-grid-form osl-loading-form">
            <?php wp_nonce_field('osl_send_index_batch'); ?>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="osl_index_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, (array) ($selectedPostTypes ?? ['post']), true)); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>حجم الدفعة الآمنة
                <input type="number" name="osl_index_batch_size" min="1" max="100" value="<?php echo esc_attr((string) ($requestedBatchSize ?? 10)); ?>">
            </label>
            <label>ابدأ من صفحة
                <input type="number" name="osl_full_scan_start_page" min="1" value="<?php echo esc_attr((string) max(1, (int) ($background['current_page'] ?? get_option('osl_full_scan_next_page', 1)))); ?>">
            </label>
            <label>التصنيفات
                <select name="osl_index_categories[]" multiple size="8">
                    <?php foreach ((array) $categories as $category) : ?>
                        <option value="<?php echo esc_attr((string) $category->term_id); ?>" <?php selected(in_array((int) $category->term_id, (array) ($selectedCategoryIds ?? []), true)); ?>>
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="osl-form-actions">
                <button type="submit" name="osl_start_background_scan" class="button button-primary">بدء المسح في الخلفية</button>
                <button type="submit" name="osl_stop_background_scan" class="button">إيقاف المسح</button>
            </div>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>مسح كامل تفاعلي</h2>
            <span class="osl-badge">Browser session</span>
        </div>
        <p class="osl-muted">هذا المسار يعرض تقدما فوريا داخل الصفحة الحالية فقط، بينما المسح الخلفي أعلاه هو الأنسب للإنتاج.</p>

        <div id="osl-full-scan-progress" class="osl-progress" hidden>
            <div class="osl-progress-top">
                <strong id="osl-full-scan-title">جاري التحضير...</strong>
                <span id="osl-full-scan-percent">0%</span>
            </div>
            <div class="osl-progress-track">
                <div id="osl-full-scan-bar" class="osl-progress-bar" style="width:0%"></div>
            </div>
            <p id="osl-full-scan-status" class="osl-progress-status">لم يبدأ المسح بعد.</p>
        </div>

        <form method="post" id="osl-auto-full-scan-form" class="osl-grid-form">
            <?php wp_nonce_field('osl_send_index_batch'); ?>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="osl_index_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, (array) ($selectedPostTypes ?? ['post']), true)); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>حجم الدفعة الآمنة
                <input type="number" name="osl_index_batch_size" min="1" max="100" value="<?php echo esc_attr((string) ($requestedBatchSize ?? 10)); ?>">
            </label>
            <label>ابدأ من صفحة
                <input type="number" name="osl_full_scan_start_page" min="1" value="<?php echo esc_attr((string) get_option('osl_full_scan_next_page', 1)); ?>">
            </label>
            <label>التصنيفات
                <select name="osl_index_categories[]" multiple size="8">
                    <?php foreach ((array) $categories as $category) : ?>
                        <option value="<?php echo esc_attr((string) $category->term_id); ?>" <?php selected(in_array((int) $category->term_id, (array) ($selectedCategoryIds ?? []), true)); ?>>
                            <?php echo esc_html($category->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit" class="button">بدء المسح التفاعلي</button>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>إعادة تحليل المحتوى المفهرس</h2>
            <span class="osl-badge">Build relations</span>
        </div>
        <p class="osl-muted">استخدم هذا بعد اكتمال الفهرسة الكاملة حتى يعيد Laravel بناء اقتراحات الروابط وهو يرى كل المقالات كأهداف متاحة.</p>
        <form method="post" class="osl-grid-form osl-loading-form">
            <?php wp_nonce_field('osl_send_index_batch'); ?>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="osl_index_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, (array) ($selectedPostTypes ?? ['post']), true)); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>أقصى عدد عناصر لهذه الضغطة
                <input type="number" name="osl_process_indexed_limit" min="10" max="1000" value="300">
            </label>
            <?php submit_button('إعادة توليد اقتراحات الروابط', 'primary', 'osl_process_indexed_content'); ?>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>تفصيل الطوابير</h2>
            <span class="osl-badge">Runtime safe</span>
        </div>
        <div class="osl-mini-grid">
            <?php foreach ((array) ($queue['by_queue'] ?? []) as $name => $total) : ?>
                <div><strong><?php echo esc_html((string) $total); ?></strong><span><?php echo esc_html((string) $name); ?></span></div>
            <?php endforeach; ?>
            <?php if (($queue['by_queue'] ?? []) === []) : ?>
                <div><strong>0</strong><span>لا توجد مهام معلقة</span></div>
            <?php endif; ?>
        </div>
    </section>
</div>
