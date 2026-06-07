<?php
$pagination = (array) ($suggestions['pagination'] ?? []);
$summary = (array) ($suggestions['summary'] ?? []);
$currentPage = max(1, (int) ($pagination['current_page'] ?? 1));
$lastPage = max(1, (int) ($pagination['last_page'] ?? 1));
$perPage = max(5, (int) ($_GET['per_page'] ?? ($pagination['per_page'] ?? 25)));
$titleBackground = (array) ($titleBackgroundState ?? []);
$titleQualityReport = (array) ($titleQualityReport ?? []);
$titleQualitySummary = (array) ($titleQualityReport['summary'] ?? []);
$titleQualityReasons = (array) ($titleQualitySummary['rejection_counts'] ?? []);
$titleQualityItems = (array) ($titleQualityReport['items'] ?? []);
$titleQualitySourceCounts = [];
$hasRejectedWithoutPending = (int) ($summary['pending'] ?? 0) === 0 && (int) ($summary['rejected'] ?? 0) > 0;
$titleQualityReasonLabels = [
    'empty_title' => 'عنوان فارغ',
    'duplicate_candidate' => 'اقتراح مكرر',
    'same_as_current_title' => 'نفس العنوان الحالي',
    'not_natural_arabic_title' => 'صياغة الاقتراح ليست مناسبة كعنوان',
    'generic_template_without_educational_intent' => 'قالب عام بدون نية تعليمية واضحة',
    'subject_not_preserved' => 'لا يحافظ على موضوع المقال',
    'lightweight_fallback_not_conservative' => 'اقتراح محلي غير محافظ',
    'safety_failed' => 'لم يمر بفحص الأمان',
    'title_too_long' => 'العنوان طويل جدا',
    'title_too_short' => 'العنوان قصير جدا',
    'semantic_and_keyword_weak' => 'ضعف دلالي وضعف كلمات مفتاحية',
    'confidence_below_quality_gate' => 'الثقة أقل من بوابة الجودة',
];
$titleQualityLabel = static fn (string $reason): string => $titleQualityReasonLabels[$reason] ?? str_replace('_', ' ', $reason);
$titleQualitySourceLabels = [
    'ai_provider' => 'AI حقيقي',
    'ai_provider_failed' => 'فشل طلب AI',
    'ai_provider_empty' => 'AI رد بدون عناوين',
    'lightweight_fallback' => 'محلي احتياطي',
    'none' => 'لم يتم توليد اقتراحات',
];
$titleQualitySourceLabel = static fn (string $source): string => $titleQualitySourceLabels[$source] ?? str_replace('_', ' ', $source);

foreach ($titleQualityItems as $titleQualityItem) {
    $titleQualityItem = (array) $titleQualityItem;
    $itemGate = (array) ($titleQualityItem['quality_gate'] ?? []);
    $source = (string) ($itemGate['source'] ?? 'none');
    $titleQualitySourceCounts[$source] = (int) ($titleQualitySourceCounts[$source] ?? 0) + 1;
}
$titleBackgroundStatusLabels = [
    'idle' => 'لم يبدأ',
    'running' => 'يعمل في الخلفية',
    'paused' => 'متوقف مؤقتا',
    'completed' => 'اكتمل',
    'failed' => 'فشل',
];
$titleBackgroundStatus = (string) ($titleBackground['status'] ?? 'idle');
$titleBackgroundPercent = (int) ($titleBackground['progress_percent'] ?? 0);
$titleSuggestionGroups = [];

foreach ((array) ($suggestions['suggestions'] ?? []) as $suggestion) {
    $suggestion = (array) $suggestion;
    $groupKey = (string) ($suggestion['external_id'] ?? $suggestion['source_url'] ?? $suggestion['source_article'] ?? $suggestion['id'] ?? '');

    if ($groupKey === '') {
        $groupKey = 'suggestion_' . (string) count($titleSuggestionGroups);
    }

    if (! isset($titleSuggestionGroups[$groupKey])) {
        $titleSuggestionGroups[$groupKey] = [
            'base' => $suggestion,
            'items' => [],
        ];
    }

    $titleSuggestionGroups[$groupKey]['items'][] = $suggestion;
}
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Title Intelligence</p>
            <h1>تحسين عناوين SEO بالذكاء الاصطناعي</h1>
            <p>اقتراحات عناوين قابلة للمراجعة والتطبيق الآمن، مع حفظ slug وإمكانية التراجع.</p>
        </div>
        <div class="osl-head-actions">
            <span class="osl-badge">Pending: <?php echo esc_html((string) ($summary['pending'] ?? 0)); ?></span>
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
            <h2>حالة معالجة العناوين الخلفية</h2>
            <span class="osl-badge"><?php echo esc_html($titleBackgroundStatusLabels[$titleBackgroundStatus] ?? $titleBackgroundStatus); ?></span>
        </div>
        <div class="osl-progress">
            <div class="osl-progress-top">
                <strong><?php echo esc_html($titleBackgroundStatusLabels[$titleBackgroundStatus] ?? $titleBackgroundStatus); ?></strong>
                <span><?php echo esc_html((string) $titleBackgroundPercent); ?>%</span>
            </div>
            <div class="osl-progress-track">
                <div class="osl-progress-bar" style="width:<?php echo esc_attr((string) $titleBackgroundPercent); ?>%"></div>
            </div>
            <p class="osl-progress-status">
                <?php
                echo esc_html(
                    'تم إرسال ' . (string) ($titleBackground['queued_items'] ?? 0)
                    . ' عنصر داخل ' . (string) ($titleBackground['queued_batches'] ?? 0)
                    . ' دفعة. الصفحة الحالية: ' . (string) ($titleBackground['current_page'] ?? 1)
                    . ' من ' . (string) ($titleBackground['total_pages'] ?? 0)
                );
                ?>
            </p>
            <div class="osl-chip-row osl-progress-meta">
                <span class="osl-chip">Batch: <?php echo esc_html((string) ($titleBackground['batch_size'] ?? 10)); ?></span>
                <span class="osl-chip">مجدول: <?php echo ! empty($titleBackground['is_scheduled']) ? 'نعم' : 'لا'; ?></span>
                <span class="osl-chip">الإجمالي: <?php echo esc_html((string) ($titleBackground['total_items'] ?? 0)); ?></span>
                <?php if (! empty($titleBackground['queue_pressure_json']['pending_jobs'])) : ?>
                    <span class="osl-chip">ضغط الطابور: <?php echo esc_html((string) $titleBackground['queue_pressure_json']['pending_jobs']); ?></span>
                <?php endif; ?>
                <?php if (! empty($titleBackground['last_error'])) : ?>
                    <span class="osl-chip is-danger"><?php echo esc_html((string) $titleBackground['last_error']); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($hasRejectedWithoutPending) : ?>
        <div class="notice notice-info">
            <p>
                لا توجد اقتراحات قيد المراجعة حاليا، لكن توجد
                <strong><?php echo esc_html((string) ($summary['rejected'] ?? 0)); ?></strong>
                اقتراحات مرفوضة. يمكنك عرض كل الحالات أو إعادة فتح المرفوض كمراجعة.
            </p>
        </div>
    <?php endif; ?>

    <details class="osl-panel" <?php echo $hasRejectedWithoutPending || ($titleQualityReasons !== []) ? 'open' : ''; ?>>
        <summary class="osl-section-summary">تشخيص فلترة اقتراحات العناوين وليس جدول الموافقة</summary>
        <p class="osl-muted">هذا التقرير يشرح الاقتراحات التي رفضتها بوابة الجودة قبل عرضها. أسباب الرفض هنا تخص العنوان المقترح المرفوض، وليست حكما على عنوان المقال الحالي. القبول والرفض يتمان من جدول مراجعة الاقتراحات أسفل الصفحة.</p>
        <?php if ($titleQualityReport['ok'] ?? false) : ?>
            <div class="osl-chip-row">
                <span class="osl-badge">آخر <?php echo esc_html((string) ($titleQualitySummary['items'] ?? count($titleQualityItems))); ?> تحليل</span>
                <?php foreach ($titleQualitySourceCounts as $source => $count) : ?>
                    <span class="osl-chip">مصدر التوليد: <?php echo esc_html($titleQualitySourceLabel((string) $source) . ' - ' . (string) $count); ?></span>
                <?php endforeach; ?>
            </div>
            <?php if ($titleQualityReasons !== []) : ?>
                <div class="osl-chip-row osl-progress-meta">
                    <?php foreach (array_slice($titleQualityReasons, 0, 8, true) as $reason => $count) : ?>
                        <span class="osl-chip"><?php echo esc_html($titleQualityLabel((string) $reason) . ': ' . (string) $count); ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else : ?>
                <p class="osl-muted">لا توجد أسباب رفض حديثة. هذا يعني أن آخر التحليلات لم تنتج اقتراحات مرفوضة من بوابة الجودة.</p>
            <?php endif; ?>

            <?php if ($titleQualityItems !== []) : ?>
                <table class="widefat striped" style="margin-top:12px">
                    <thead>
                        <tr>
                            <th>المقال الحالي</th>
                            <th>نتيجة العنوان الحالي</th>
                            <th>الحالة</th>
                            <th>أسباب رفض اقتراحات لم تعرض</th>
                            <th>أمثلة من الاقتراحات المرفوضة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($titleQualityItems, 0, 5) as $qualityItem) : ?>
                            <?php
                            $qualityItem = (array) $qualityItem;
                            $itemGate = (array) ($qualityItem['quality_gate'] ?? []);
                            $itemReasons = (array) ($itemGate['rejection_counts'] ?? []);
                            $itemSamples = (array) ($itemGate['sample_rejections'] ?? []);
                            $itemSource = (string) ($itemGate['source'] ?? 'none');
                            $itemAiError = trim((string) ($itemGate['ai_error_message'] ?? ''));
                            $itemAiBody = trim((string) ($itemGate['ai_provider_body_preview'] ?? ''));
                            $itemAiModel = trim((string) ($itemGate['ai_model'] ?? ''));
                            $itemAiCooldowns = (array) ($itemGate['ai_cooldowns'] ?? []);
                            $itemAiAttempts = (array) ($itemGate['ai_attempts'] ?? []);
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html((string) ($qualityItem['title'] ?? '')); ?></strong>
                                    <?php if (! empty($qualityItem['url'])) : ?>
                                        <br><a href="<?php echo esc_url((string) $qualityItem['url']); ?>" target="_blank" rel="noopener">فتح</a>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html((string) ($qualityItem['overall_score'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($qualityItem['recommendation_status'] ?? '')); ?></td>
                                <td>
                                    <div class="osl-chip-row">
                                        <span class="osl-chip"><?php echo esc_html($titleQualitySourceLabel($itemSource)); ?></span>
                                        <?php if ($itemAiModel !== '') : ?>
                                            <span class="osl-chip">Model: <?php echo esc_html($itemAiModel); ?></span>
                                        <?php endif; ?>
                                        <?php if (! empty($itemGate['ai_provider_status'])) : ?>
                                            <span class="osl-chip">HTTP <?php echo esc_html((string) $itemGate['ai_provider_status']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($itemAiCooldowns !== []) : ?>
                                        <div class="osl-chip-row">
                                            <?php foreach (array_slice($itemAiCooldowns, 0, 3) as $cooldown) : ?>
                                                <?php $cooldown = (array) $cooldown; ?>
                                                <span class="osl-chip is-danger"><?php echo esc_html('Cooldown: ' . (string) ($cooldown['model'] ?? '') . ' / ' . (string) ($cooldown['reset_seconds'] ?? '') . 's'); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($itemAiError !== '') : ?>
                                        <small class="osl-muted"><?php echo esc_html($itemAiError); ?></small>
                                    <?php endif; ?>
                                    <?php if ($itemAiBody !== '') : ?>
                                        <br><small class="osl-muted"><?php echo esc_html($itemAiBody); ?></small>
                                    <?php endif; ?>
                                    <?php if ($itemAiAttempts !== []) : ?>
                                        <div class="osl-chip-row">
                                            <?php foreach (array_slice($itemAiAttempts, 0, 3) as $attempt) : ?>
                                                <?php $attempt = (array) $attempt; ?>
                                                <span class="osl-chip"><?php echo esc_html((string) ($attempt['model'] ?? '') . ' ' . (string) ($attempt['variant'] ?? 'attempt') . ': ' . (string) ($attempt['status'] ?? '')); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($itemReasons !== []) : ?>
                                        <div class="osl-chip-row">
                                            <?php foreach (array_slice($itemReasons, 0, 4, true) as $reason => $count) : ?>
                                                <span class="osl-chip"><?php echo esc_html($titleQualityLabel((string) $reason) . ': ' . (string) $count); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else : ?>
                                        <span class="osl-muted">لا يوجد رفض مسجل</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($itemSamples !== []) : ?>
                                        <?php foreach (array_slice($itemSamples, 0, 2) as $sample) : ?>
                                            <div>
                                                <strong><?php echo esc_html((string) ($sample['title_sample'] ?? '')); ?></strong>
                                                <br><small class="osl-muted"><?php echo esc_html($titleQualityLabel((string) ($sample['reason'] ?? ''))); ?></small>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <span class="osl-muted">لا توجد أمثلة محفوظة</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php else : ?>
            <p class="osl-muted"><?php echo esc_html((string) ($titleQualityReport['message'] ?? 'تعذر تحميل تقرير جودة العناوين حاليا.')); ?></p>
        <?php endif; ?>
    </details>

    <details class="osl-panel">
        <summary class="osl-section-summary">إعدادات محرك العناوين</summary>
        <form method="post" action="options.php" class="osl-grid-form">
            <?php settings_fields('osl_title_settings'); ?>
            <label>الوضع
                <select name="osl_title_seo_mode">
                    <option value="lightweight" <?php selected(get_option('osl_title_seo_mode', 'lightweight'), 'lightweight'); ?>>Lightweight SEO Intelligence</option>
                    <option value="giant" <?php selected(get_option('osl_title_seo_mode', 'lightweight'), 'giant'); ?>>Giant AI SEO Engine</option>
                </select>
            </label>
            <label>أسلوب التوليد
                <select name="osl_title_style">
                    <?php foreach (['balanced' => 'متوازن', 'seo' => 'SEO', 'theological' => 'لاهوتي', 'readable' => 'سهل القراءة'] as $value => $label) : ?>
                        <option value="<?php echo esc_attr($value); ?>" <?php selected(get_option('osl_title_style', 'balanced'), $value); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>أقل طول <input type="number" name="osl_title_min_length" value="<?php echo esc_attr((string) get_option('osl_title_min_length', 28)); ?>" min="10" max="80"></label>
            <label>أقصى طول <input type="number" name="osl_title_max_length" value="<?php echo esc_attr((string) get_option('osl_title_max_length', 68)); ?>" min="40" max="120"></label>
            <label>صرامة SEO <input type="number" step="0.01" name="osl_title_seo_strictness" value="<?php echo esc_attr((string) get_option('osl_title_seo_strictness', 0.70)); ?>" min="0" max="1"></label>
            <label>الصرامة اللاهوتية <input type="number" step="0.01" name="osl_title_theological_strictness" value="<?php echo esc_attr((string) get_option('osl_title_theological_strictness', 0.90)); ?>" min="0" max="1"></label>
            <label>حد Auto الآمن <input type="number" step="0.01" name="osl_title_auto_confidence_threshold" value="<?php echo esc_attr((string) get_option('osl_title_auto_confidence_threshold', 0.92)); ?>" min="0" max="1"></label>
            <label>عدد الاقتراحات <input type="number" name="osl_title_max_suggestions_per_article" value="<?php echo esc_attr((string) get_option('osl_title_max_suggestions_per_article', 6)); ?>" min="1" max="8"></label>
            <label class="osl-check"><input type="hidden" name="osl_title_review_required" value="0"><input type="checkbox" name="osl_title_review_required" value="1" <?php checked((int) get_option('osl_title_review_required', 1), 1); ?>> المراجعة مطلوبة</label>
            <label class="osl-check"><input type="hidden" name="osl_title_strict_safety" value="0"><input type="checkbox" name="osl_title_strict_safety" value="1" <?php checked((int) get_option('osl_title_strict_safety', 1), 1); ?>> أمان صارم</label>
            <label class="osl-check"><input type="hidden" name="osl_title_allow_lightweight_fallback" value="0"><input type="checkbox" name="osl_title_allow_lightweight_fallback" value="1" <?php checked((int) get_option('osl_title_allow_lightweight_fallback', 1), 1); ?>> اقتراحات محلية آمنة عند تعذر AI</label>
            <label class="osl-check"><input type="hidden" name="osl_title_auto_mode_enabled" value="0"><input type="checkbox" name="osl_title_auto_mode_enabled" value="1" <?php checked((int) get_option('osl_title_auto_mode_enabled', 0), 1); ?>> Auto Mode اختياري</label>
            <label>تصنيفات Auto Mode<textarea name="osl_title_auto_allowed_categories" rows="3"><?php echo esc_textarea((string) get_option('osl_title_auto_allowed_categories', '')); ?></textarea></label>
            <?php submit_button('حفظ إعدادات العناوين'); ?>
        </form>
    </details>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>تشغيل معالجة العناوين</h2>
            <span class="osl-badge">Queue safe</span>
        </div>
        <form method="post" class="osl-filter-bar osl-loading-form">
            <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
            <select name="scope">
                <option value="only_weak_titles">العناوين الضعيفة فقط</option>
                <option value="only_long_titles">العناوين الطويلة فقط</option>
                <option value="only_duplicated_titles">العناوين المكررة فقط</option>
                <option value="entire_site">كل الموقع تدريجيًا</option>
            </select>
            <?php foreach ((array) ($availablePostTypes ?? ['post' => 'المقالات', 'page' => 'الصفحات']) as $type => $label) : ?>
                <label class="osl-check"><input type="checkbox" name="post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked($type === 'post'); ?>> <?php echo esc_html((string) $label); ?></label>
            <?php endforeach; ?>
            <label>حجم الدفعة
                <input type="number" name="batch_size" min="1" max="50" value="10">
            </label>
            <select name="categories[]" multiple size="4">
                <?php foreach ($categories as $category) : ?>
                    <option value="<?php echo esc_attr((string) $category->term_id); ?>"><?php echo esc_html($category->name); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button button-primary" name="osl_title_action" value="process">بدء/إعادة من البداية</button>
            <button class="button" name="osl_title_action" value="stop_background">إيقاف معالجة العناوين</button>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>جدول مراجعة اقتراحات العناوين</h2>
            <span class="osl-badge">قبول أو رفض</span>
        </div>
        <p class="osl-muted">الاقتراحات التي تظهر في الجدول التالي هي فقط التي اجتازت فلتر الجودة ويمكن مراجعتها. تقرير التشخيص بالأعلى لا يحتوي أزرار قبول أو رفض لأنه يعرض اقتراحات تم رفضها قبل الحفظ.</p>
    </section>

    <form method="get" class="osl-filter-bar">
        <input type="hidden" name="page" value="orsozox-smart-links-titles">
        <input class="osl-search-input" type="search" name="s" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>" placeholder="بحث في المقال أو العنوان">
        <select name="status">
            <?php foreach (['pending' => 'قيد المراجعة', 'approved' => 'مقبولة', 'rejected' => 'مرفوضة', 'applied' => 'مطبقة', 'rolled_back' => 'تم التراجع', '' => 'كل الحالات'] as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($_GET['status'] ?? 'pending'), $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <select name="type">
            <option value="">كل الأنواع</option>
            <?php foreach (['seo', 'balanced', 'short', 'theological', 'readable', 'educational'] as $type) : ?>
                <option value="<?php echo esc_attr($type); ?>" <?php selected((string) ($_GET['type'] ?? ''), $type); ?>><?php echo esc_html($type); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="number" step="0.01" name="min_confidence" value="<?php echo esc_attr((string) ($_GET['min_confidence'] ?? '')); ?>" placeholder="أقل ثقة">
        <select name="sort">
            <option value="confidence" <?php selected((string) ($_GET['sort'] ?? 'confidence'), 'confidence'); ?>>الثقة</option>
            <option value="seo_score" <?php selected((string) ($_GET['sort'] ?? ''), 'seo_score'); ?>>SEO score</option>
            <option value="type" <?php selected((string) ($_GET['sort'] ?? ''), 'type'); ?>>النوع</option>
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
        <div class="notice notice-warning"><p><?php echo esc_html($suggestions['message'] ?? 'تعذر تحميل اقتراحات العناوين.'); ?></p></div>
    <?php endif; ?>

    <div class="osl-bulk-bar">
        <form method="post" class="osl-loading-form">
            <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
            <input type="hidden" name="osl_title_action" value="bulk_reject_all">
            <input type="hidden" name="filter_status" value="<?php echo esc_attr((string) ($_GET['status'] ?? 'pending')); ?>">
            <input type="hidden" name="filter_search" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>">
            <input type="hidden" name="filter_type" value="<?php echo esc_attr((string) ($_GET['type'] ?? '')); ?>">
            <input type="hidden" name="filter_category" value="<?php echo esc_attr((string) ($_GET['category'] ?? '')); ?>">
            <input type="hidden" name="filter_min_confidence" value="<?php echo esc_attr((string) ($_GET['min_confidence'] ?? '')); ?>">
            <button class="button" onclick="return confirm('سيتم رفض كل اقتراحات العناوين المطابقة للفلاتر الحالية. هل تريد المتابعة؟');">رفض كل النتائج الحالية</button>
        </form>
        <form method="post" class="osl-loading-form">
            <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
            <input type="hidden" name="osl_title_action" value="bulk_delete_all">
            <input type="hidden" name="filter_status" value="<?php echo esc_attr((string) ($_GET['status'] ?? 'pending')); ?>">
            <input type="hidden" name="filter_search" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>">
            <input type="hidden" name="filter_type" value="<?php echo esc_attr((string) ($_GET['type'] ?? '')); ?>">
            <input type="hidden" name="filter_category" value="<?php echo esc_attr((string) ($_GET['category'] ?? '')); ?>">
            <input type="hidden" name="filter_min_confidence" value="<?php echo esc_attr((string) ($_GET['min_confidence'] ?? '')); ?>">
            <button class="button" onclick="return confirm('سيتم حذف الاقتراحات غير المطبقة المطابقة للفلاتر الحالية. العناوين المطبقة لن يتم حذفها. هل تريد المتابعة؟');">حذف الاقتراحات الحالية غير المطبقة</button>
        </form>
    </div>

    <?php if ((int) ($summary['rejected'] ?? 0) > 0) : ?>
        <div class="osl-bulk-bar">
            <form method="post" class="osl-loading-form">
                <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
                <input type="hidden" name="osl_title_action" value="bulk_reopen_rejected">
                <input type="hidden" name="filter_search" value="<?php echo esc_attr((string) ($_GET['s'] ?? '')); ?>">
                <input type="hidden" name="filter_type" value="<?php echo esc_attr((string) ($_GET['type'] ?? '')); ?>">
                <input type="hidden" name="filter_category" value="<?php echo esc_attr((string) ($_GET['category'] ?? '')); ?>">
                <input type="hidden" name="filter_min_confidence" value="<?php echo esc_attr((string) ($_GET['min_confidence'] ?? '')); ?>">
                <button class="button" onclick="return confirm('سيتم تحويل الاقتراحات المرفوضة المطابقة للفلاتر الحالية إلى قيد المراجعة. هل تريد المتابعة؟');">إعادة فتح المرفوض كمراجعة</button>
            </form>
        </div>
    <?php endif; ?>

    <form id="osl-title-bulk-form" method="post" class="osl-loading-form">
        <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
        <input type="hidden" name="osl_title_action" value="bulk_review">
        <div class="osl-bulk-bar">
            <select name="bulk_status">
                <option value="pending">إعادة فتح كمراجعة</option>
                <option value="approved">قبول جماعي بدون تطبيق محلي</option>
                <option value="rejected">رفض جماعي</option>
            </select>
            <button class="button">تنفيذ على المحدد</button>
        </div>
    </form>

    <div class="osl-table-wrap">
        <table class="widefat striped osl-data-table">
            <thead>
                <tr>
                    <th><input type="checkbox" data-osl-select=".osl-title-check"></th>
                    <th>المقال</th>
                    <th>المقارنة</th>
                    <th>الجودة</th>
                    <th>تفسير القرار</th>
                    <th>الإجراء</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($titleSuggestionGroups as $suggestionGroup) : ?>
                    <?php
                    $groupItems = array_values((array) ($suggestionGroup['items'] ?? []));
                    $suggestion = (array) ($suggestionGroup['base'] ?? ($groupItems[0] ?? []));
                    $suggestionMetadata = (array) ($suggestion['metadata'] ?? []);
                    $suggestionGate = (array) ($suggestion['quality_gate'] ?? []);
                    $suggestionOptions = [];

                    foreach ($groupItems as $item) {
                        $item = (array) $item;
                        $suggestionOptions[] = [
                            'id' => (int) ($item['id'] ?? 0),
                            'title' => (string) ($item['suggested_title'] ?? ''),
                            'type' => (string) ($item['suggestion_type'] ?? ''),
                            'status' => (string) ($item['status'] ?? ''),
                            'confidence' => (float) ($item['confidence'] ?? 0),
                            'score' => (float) ($item['score'] ?? 0),
                            'reason' => (string) ($item['reason'] ?? ''),
                            'explanation' => (string) ($item['semantic_explanation'] ?? $item['seo_explanation'] ?? ''),
                        ];
                    }
                    ?>
                    <tr class="osl-title-group-row" data-title-options="<?php echo esc_attr(wp_json_encode($suggestionOptions, JSON_UNESCAPED_UNICODE)); ?>">
                        <td><input class="osl-title-check js-title-group-check" form="osl-title-bulk-form" type="checkbox" name="suggestion_ids[]" value="<?php echo esc_attr((string) ($suggestion['id'] ?? 0)); ?>"></td>
                        <td>
                            <strong><?php echo esc_html((string) ($suggestion['source_article'] ?? '')); ?></strong>
                            <small><?php echo esc_html((string) ($suggestion['category_path'] ?? '')); ?></small>
                            <a href="<?php echo esc_url((string) ($suggestion['source_url'] ?? '')); ?>" target="_blank" rel="noopener">فتح المقال</a>
                        </td>
                        <td>
                            <div class="osl-title-old"><?php echo esc_html((string) ($suggestion['current_title'] ?? '')); ?></div>
                            <?php if (count($groupItems) > 1) : ?>
                                <select class="widefat js-title-choice" aria-label="Title suggestion">
                                    <?php foreach ($groupItems as $item) : ?>
                                        <?php $item = (array) $item; ?>
                                        <option
                                            value="<?php echo esc_attr((string) ($item['id'] ?? 0)); ?>"
                                            data-title="<?php echo esc_attr((string) ($item['suggested_title'] ?? '')); ?>"
                                        >
                                            <?php echo esc_html((string) ($item['suggested_title'] ?? '') . ' - ' . (string) ($item['suggestion_type'] ?? '') . ' - ' . (string) ($item['confidence'] ?? '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                            <div class="osl-title-new js-title-selected"><?php echo esc_html((string) ($suggestion['suggested_title'] ?? '')); ?></div>
                            <div class="osl-chip-row">
                                <span class="osl-chip js-title-type"><?php echo esc_html((string) ($suggestion['suggestion_type'] ?? '')); ?></span>
                                <span class="osl-chip js-title-status"><?php echo esc_html((string) ($suggestion['status'] ?? '')); ?></span>
                                <?php if (count($groupItems) > 1) : ?>
                                    <span class="osl-chip"><?php echo esc_html((string) count($groupItems)); ?> options</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <meter min="0" max="1" value="<?php echo esc_attr((string) ($suggestion['confidence'] ?? 0)); ?>"></meter>
                            <strong class="js-title-confidence"><?php echo esc_html((string) ($suggestion['confidence'] ?? '')); ?></strong>
                            <small>SEO: <span class="js-title-score"><?php echo esc_html((string) ($suggestion['score'] ?? '')); ?></span></small>
                            <?php if ($suggestionMetadata !== []) : ?>
                                <div class="osl-chip-row">
                                    <?php if (array_key_exists('current_score', $suggestionMetadata)) : ?>
                                        <span class="osl-chip">الحالي: <?php echo esc_html((string) $suggestionMetadata['current_score']); ?></span>
                                    <?php endif; ?>
                                    <?php if (array_key_exists('minimum_candidate_confidence', $suggestionMetadata)) : ?>
                                        <span class="osl-chip">حد القبول: <?php echo esc_html((string) $suggestionMetadata['minimum_candidate_confidence']); ?></span>
                                    <?php endif; ?>
                                    <?php if (! empty($suggestionMetadata['quality_gate_version'])) : ?>
                                        <span class="osl-chip">Gate v2</span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <?php if (! empty($suggestionGate['rejection_counts'])) : ?>
                                <small class="osl-muted">تمت فلترة بدائل أضعف لهذا المقال قبل عرض هذا الاقتراح.</small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <p class="js-title-reason"><?php echo esc_html((string) ($suggestion['reason'] ?? '')); ?></p>
                            <small class="js-title-explanation"><?php echo esc_html((string) ($suggestion['semantic_explanation'] ?? $suggestion['seo_explanation'] ?? '')); ?></small>
                            <?php if (($suggestion['safety_flags'] ?? []) !== []) : ?>
                                <div class="osl-chip-row"><?php foreach ((array) $suggestion['safety_flags'] as $flag) : ?><span class="osl-chip is-danger"><?php echo esc_html((string) $flag); ?></span><?php endforeach; ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form method="post" class="osl-row-actions osl-loading-form">
                                <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
                                <input type="hidden" name="osl_title_action" value="review">
                                <input class="js-title-suggestion-id" type="hidden" name="suggestion_id" value="<?php echo esc_attr((string) ($suggestion['id'] ?? 0)); ?>">
                                <input class="js-title-final" type="text" name="final_title" value="<?php echo esc_attr((string) ($suggestion['suggested_title'] ?? '')); ?>">
                                <button class="button button-primary" name="review_status" value="approved">قبول وتطبيق</button>
                                <button class="button" name="review_status" value="edited">تطبيق بعد التعديل</button>
                                <button class="button" name="review_status" value="rejected">رفض</button>
                            </form>
                            <?php if (($suggestion['status'] ?? '') === 'applied') : ?>
                                <form method="post" class="osl-row-actions osl-loading-form">
                                    <?php wp_nonce_field('osl_title_action', 'osl_title_nonce'); ?>
                                    <input type="hidden" name="osl_title_action" value="rollback">
                                    <input type="hidden" name="suggestion_id" value="<?php echo esc_attr((string) ($suggestion['id'] ?? 0)); ?>">
                                    <button class="button">استعادة العنوان السابق</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if ($titleSuggestionGroups === []) : ?>
                    <tr><td colspan="6"><div class="osl-empty">لا توجد اقتراحات عناوين مطابقة للفلاتر الحالية.</div></td></tr>
                <?php endif; ?>
                <?php if ($titleSuggestionGroups === [] && $hasRejectedWithoutPending) : ?>
                    <tr><td colspan="6"><div class="osl-empty">توجد اقتراحات مرفوضة. اختر كل الحالات أو استخدم زر إعادة فتح المرفوض كمراجعة.</div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="osl-pagination">
        <span><?php echo esc_html('الصفحة ' . $currentPage . ' من ' . $lastPage . ' - الإجمالي: ' . (string) ($pagination['total'] ?? 0)); ?></span>
        <?php
        $baseArgs = array_filter([
            'page' => 'orsozox-smart-links-titles',
            'status' => $_GET['status'] ?? 'pending',
            'type' => $_GET['type'] ?? '',
            's' => $_GET['s'] ?? '',
            'min_confidence' => $_GET['min_confidence'] ?? '',
            'sort' => $_GET['sort'] ?? 'confidence',
            'direction' => $_GET['direction'] ?? 'desc',
            'per_page' => $perPage,
        ], static fn ($value): bool => $value !== '');
        ?>
        <a class="button <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => max(1, $currentPage - 1)]), admin_url('admin.php'))); ?>">السابق</a>
        <a class="button <?php echo $currentPage >= $lastPage ? 'disabled' : ''; ?>" href="<?php echo esc_url(add_query_arg(array_merge($baseArgs, ['paged' => min($lastPage, $currentPage + 1)]), admin_url('admin.php'))); ?>">التالي</a>
    </div>

    <script>
        document.querySelectorAll('.osl-title-group-row').forEach(function (row) {
            var choice = row.querySelector('.js-title-choice');

            if (! choice) {
                return;
            }

            var options = [];

            try {
                options = JSON.parse(row.getAttribute('data-title-options') || '[]');
            } catch (error) {
                options = [];
            }

            var findOption = function (id) {
                return options.find(function (option) {
                    return String(option.id) === String(id);
                }) || options[0] || {};
            };

            var setText = function (selector, value) {
                var element = row.querySelector(selector);

                if (element) {
                    element.textContent = value || '';
                }
            };

            var setValue = function (selector, value) {
                var element = row.querySelector(selector);

                if (element) {
                    element.value = value || '';
                }
            };

            choice.addEventListener('change', function () {
                var selected = findOption(choice.value);

                setText('.js-title-selected', selected.title);
                setText('.js-title-type', selected.type);
                setText('.js-title-status', selected.status);
                setText('.js-title-confidence', selected.confidence);
                setText('.js-title-score', selected.score);
                setText('.js-title-reason', selected.reason);
                setText('.js-title-explanation', selected.explanation);
                setValue('.js-title-final', selected.title);
                setValue('.js-title-suggestion-id', selected.id);
                setValue('.js-title-group-check', selected.id);
            });
        });
    </script>
</div>
