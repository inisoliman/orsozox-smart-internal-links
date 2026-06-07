<div class="wrap osl-wrap osl-shell" dir="rtl">
    <div class="osl-page-head">
        <div>
            <p class="osl-kicker">Connection & AI Runtime</p>
            <h1>اختبار الاتصال والذكاء الاصطناعي</h1>
            <p>استخدم المزامنة أولًا حتى تنتقل إعدادات AI من WordPress إلى Laravel داخل طلب موقع ويتم حفظ المفتاح مشفرًا.</p>
        </div>
    </div>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>اختبارات الاتصال</h2>
            <span class="osl-badge">Signed API</span>
        </div>

        <form method="post" class="osl-toolbar">
            <?php wp_nonce_field('osl_test_health'); ?>
            <?php submit_button('اختبار الصحة العامة', 'secondary', 'osl_test_health', false); ?>
        </form>

        <form method="post" class="osl-toolbar">
            <?php wp_nonce_field('osl_test_connection'); ?>
            <?php submit_button('اختبار الاتصال الموقع', 'secondary', 'osl_test_connection', false); ?>
        </form>

        <form method="post" class="osl-toolbar">
            <?php wp_nonce_field('osl_sync_settings'); ?>
            <?php submit_button('مزامنة إعدادات AI مع Laravel', 'primary', 'osl_sync_settings', false); ?>
        </form>

        <form method="post" class="osl-toolbar">
            <?php wp_nonce_field('osl_test_deep_health'); ?>
            <?php submit_button('اختبار الصحة العميق والـ AI', 'secondary', 'osl_test_deep_health', false); ?>
        </form>
    </section>

    <section class="osl-panel">
        <div class="osl-panel-head">
            <h2>توافق WordPress AI</h2>
            <span class="osl-badge">WordPress <?php echo esc_html((string) ($wpAiStatus['version'] ?? get_bloginfo('version'))); ?></span>
        </div>
        <div class="osl-mini-grid">
            <div><strong><?php echo ! empty($wpAiStatus['abilities_api_available']) ? 'نعم' : 'لا'; ?></strong><span>Abilities API</span></div>
            <div><strong><?php echo ! empty($wpAiStatus['ai_client_available']) ? 'نعم' : 'لا'; ?></strong><span>AI Client</span></div>
            <div><strong><?php echo ! empty($wpAiStatus['connectors_api_available']) ? 'نعم' : 'لا'; ?></strong><span>Connectors API</span></div>
            <div><strong><?php echo ! empty($wpAiStatus['client_side_abilities_available']) ? 'نعم' : 'لا'; ?></strong><span>Client abilities module</span></div>
        </div>
        <p class="osl-muted">عند توفر WordPress 7 AI/Abilities API، تسجل الإضافة قدرات قراءة آمنة لحالة النظام والطوابير ومصادر sitemap بدون تعديل المحتوى.</p>
    </section>

    <?php if (isset($result)) : ?>
        <pre class="osl-debug"><?php echo esc_html(wp_json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); ?></pre>
    <?php endif; ?>
</div>
