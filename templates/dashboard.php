<?php
$cards = (array) ($overview['cards'] ?? []);
$modules = (array) ($overview['modules'] ?? []);
$analyticsData = (array) ($analytics['analytics'] ?? []);
$graphData = (array) ($graph['graph'] ?? []);
$health = (array) ($modules['system_health'] ?? []);
?>
<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-hero">
        <div>
            <p class="osl-kicker">Orsozox Smart Internal Links</p>
            <h1>مركز التحكم الدلالي والذكاء الاصطناعي</h1>
            <p>لوحة تشغيل إنتاجية لمراقبة الروابط الداخلية، العناوين، الطوابير، السلامة، والتحليلات الدلالية بدون أي تعديل مباشر على HTML.</p>
        </div>
        <div class="osl-health-strip">
            <span class="<?php echo ! empty($health['emergency_stop']) ? 'osl-dot is-danger' : 'osl-dot is-ok'; ?>"></span>
            <strong><?php echo ! empty($health['emergency_stop']) ? 'إيقاف طوارئ مفعل' : 'النظام يعمل'; ?></strong>
            <span><?php echo ! empty($health['ai_execution']) ? 'AI فعلي' : 'محاكاة آمنة'; ?></span>
        </div>
    </div>

    <?php if (! ($overview['ok'] ?? false)) : ?>
        <div class="notice notice-warning"><p><?php echo esc_html((string) ($overview['message'] ?? 'تعذر تحميل لوحة التحكم من Laravel.')); ?></p></div>
    <?php endif; ?>

    <div class="osl-metric-grid">
        <?php
        $metricLabels = [
            'indexed_content' => 'محتوى مفهرس',
            'semantic_candidates' => 'مرشحات دلالية',
            'pending_link_suggestions' => 'روابط تنتظر المراجعة',
            'approved_link_suggestions' => 'روابط مقبولة',
            'pending_title_suggestions' => 'عناوين تنتظر المراجعة',
            'applied_titles' => 'عناوين مطبقة',
            'rollback_points' => 'نقاط تراجع',
            'ai_requests_today' => 'طلبات AI اليوم',
        ];
        foreach ($metricLabels as $key => $label) :
            ?>
            <div class="osl-metric-card">
                <span><?php echo esc_html($label); ?></span>
                <strong><?php echo esc_html((string) ($cards[$key] ?? 0)); ?></strong>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="osl-module-grid">
        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>Semantic Overview</h2>
                <span class="osl-badge">Live</span>
            </div>
            <?php $semantic = (array) ($modules['semantic_overview'] ?? []); ?>
            <div class="osl-mini-grid">
                <div><strong><?php echo esc_html((string) ($semantic['with_candidates'] ?? 0)); ?></strong><span>مقالات لها مرشحات</span></div>
                <div><strong><?php echo esc_html((string) ($semantic['cluster_count'] ?? 0)); ?></strong><span>تجمعات موضوعية</span></div>
                <div><strong><?php echo esc_html((string) ($semantic['orphan_estimate'] ?? 0)); ?></strong><span>محتوى يحتاج ربط</span></div>
            </div>
        </section>

        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>SEO Intelligence</h2>
                <span class="osl-badge">Titles</span>
            </div>
            <?php $seo = (array) ($modules['seo_intelligence'] ?? []); ?>
            <div class="osl-score-row">
                <span>متوسط جودة العنوان</span>
                <meter min="0" max="1" value="<?php echo esc_attr((string) ($seo['average_title_score'] ?? 0)); ?>"></meter>
                <strong><?php echo esc_html((string) ($seo['average_title_score'] ?? 0)); ?></strong>
            </div>
            <p class="osl-muted">عناوين ضعيفة أو طويلة أو معرضة للتكرار: <?php echo esc_html((string) ($seo['weak_titles'] ?? 0)); ?></p>
        </section>

        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>AI Usage</h2>
                <span class="osl-badge">Budget</span>
            </div>
            <?php $ai = (array) ($modules['ai_usage'] ?? []); ?>
            <div class="osl-mini-grid">
                <div><strong><?php echo esc_html((string) ($ai['requests_today'] ?? 0)); ?></strong><span>طلبات اليوم</span></div>
                <div><strong><?php echo esc_html((string) ($ai['tokens_today'] ?? 0)); ?></strong><span>Token</span></div>
                <div><strong><?php echo esc_html((string) ($ai['estimated_cost_today'] ?? 0)); ?></strong><span>تكلفة تقديرية</span></div>
            </div>
        </section>

        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>Queue Monitor</h2>
                <span class="osl-badge">Shared hosting</span>
            </div>
            <?php $queue = (array) ($modules['queue'] ?? []); ?>
            <div class="osl-mini-grid">
                <div><strong><?php echo esc_html((string) ($queue['pending_jobs'] ?? 0)); ?></strong><span>معلقة</span></div>
                <div><strong><?php echo esc_html((string) ($queue['failed_jobs'] ?? 0)); ?></strong><span>فاشلة</span></div>
                <div><strong><?php echo esc_html((string) ($queue['max_jobs_per_cycle'] ?? 0)); ?></strong><span>لكل دورة</span></div>
            </div>
        </section>
    </div>

    <div class="osl-two-column">
        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>Semantic Site Graph</h2>
                <span class="osl-badge"><?php echo esc_html((string) count((array) ($graphData['edges'] ?? []))); ?> علاقة</span>
            </div>
            <div class="osl-graph-preview">
                <?php foreach (array_slice((array) ($graphData['edges'] ?? []), 0, 10) as $edge) : ?>
                    <div>
                        <span><?php echo esc_html((string) ($edge['anchor'] ?? '')); ?></span>
                        <strong><?php echo esc_html((string) ($edge['label'] ?? 'semantic')); ?></strong>
                        <meter min="0" max="1" value="<?php echo esc_attr((string) ($edge['confidence'] ?? 0)); ?>"></meter>
                    </div>
                <?php endforeach; ?>
                <?php if (($graphData['edges'] ?? []) === []) : ?>
                    <p class="osl-empty">لا توجد علاقات دلالية كافية بعد. ابدأ بالفهرسة ثم راجع الاقتراحات.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="osl-panel">
            <div class="osl-panel-head">
                <h2>Enterprise Analytics</h2>
                <span class="osl-badge">Quality</span>
            </div>
            <?php $linkQuality = (array) ($analyticsData['link_quality'] ?? []); ?>
            <?php $titleQuality = (array) ($analyticsData['title_quality'] ?? []); ?>
            <div class="osl-score-row">
                <span>متوسط ثقة الروابط</span>
                <meter min="0" max="1" value="<?php echo esc_attr((string) ($linkQuality['average_confidence'] ?? 0)); ?>"></meter>
                <strong><?php echo esc_html((string) ($linkQuality['average_confidence'] ?? 0)); ?></strong>
            </div>
            <div class="osl-score-row">
                <span>متوسط جودة العناوين</span>
                <meter min="0" max="1" value="<?php echo esc_attr((string) ($titleQuality['average_score'] ?? 0)); ?>"></meter>
                <strong><?php echo esc_html((string) ($titleQuality['average_score'] ?? 0)); ?></strong>
            </div>
            <p class="osl-muted">كل الأرقام للقراءة والمراجعة. التطبيق النهائي يظل عبر مراجعة أو Auto Mode مشروط بالسلامة.</p>
        </section>
    </div>
</div>
