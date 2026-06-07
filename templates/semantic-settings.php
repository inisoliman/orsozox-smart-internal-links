<div class="wrap osl-wrap">
    <h1>محرك الدلالة العربي</h1>
    <p>كل إعداد هنا قابل للتعديل من لوحة التحكم، مع افتراضات آمنة للاستضافة المشتركة.</p>

    <form method="post" action="options.php">
        <?php settings_fields('osl_semantic_settings'); ?>

        <h2>أوضاع التشغيل</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="osl_semantic_engine_mode">وضع المحرك</label></th>
                <td>
                    <select id="osl_semantic_engine_mode" name="osl_semantic_engine_mode">
                        <option value="minimal" <?php selected(get_option('osl_semantic_engine_mode', 'minimal'), 'minimal'); ?>>Minimal Smart Semantic Engine</option>
                        <option value="ai_assisted" <?php selected(get_option('osl_semantic_engine_mode', 'minimal'), 'ai_assisted'); ?>>AI Assisted Semantic Engine</option>
                        <option value="giant" <?php selected(get_option('osl_semantic_engine_mode', 'minimal'), 'giant'); ?>>Giant AI Semantic Engine</option>
                    </select>
                    <p class="description">Minimal يعمل بالقواعد والقاموس. AI Assisted وGiant يستخدمان مزود AI عند تفعيل التنفيذ وإيقاف المحاكاة.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_embedding_mode">وضع الفهرسة الدلالية</label></th>
                <td>
                    <select id="osl_embedding_mode" name="osl_embedding_mode">
                        <option value="lightweight" <?php selected(get_option('osl_embedding_mode', 'lightweight'), 'lightweight'); ?>>Lightweight Semantic Indexing</option>
                        <option value="advanced" <?php selected(get_option('osl_embedding_mode', 'lightweight'), 'advanced'); ?>>Advanced Embeddings Engine</option>
                        <option value="multilingual" <?php selected(get_option('osl_embedding_mode', 'lightweight'), 'multilingual'); ?>>Multilingual Embeddings Preparation</option>
                        <option value="arabic_focused" <?php selected(get_option('osl_embedding_mode', 'lightweight'), 'arabic_focused'); ?>>Arabic-focused Embeddings Preparation</option>
                    </select>
                    <p class="description">الأوضاع المتقدمة تخزن vector محلي آمن وتعمل بدفعات أصغر. قواعد Qdrant أو Weaviate أو ChromaDB تبقى غير مطلوبة الآن.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">محاكاة الذكاء الاصطناعي</th>
                <td>
                    <input type="hidden" name="osl_ai_simulation_mode" value="0">
                    <label><input type="checkbox" name="osl_ai_simulation_mode" value="1" <?php checked((int) get_option('osl_ai_simulation_mode', 1), 1); ?>> تشغيل آمن بدون طلبات AI فعلية</label>
                </td>
            </tr>
            <tr>
                <th scope="row">تنفيذ AI فعليًا</th>
                <td>
                    <input type="hidden" name="osl_ai_execution_enabled" value="0">
                    <label><input type="checkbox" name="osl_ai_execution_enabled" value="1" <?php checked((int) get_option('osl_ai_execution_enabled', 0), 1); ?>> السماح بإرسال طلبات فعلية إلى مزود الذكاء الاصطناعي</label>
                </td>
            </tr>
        </table>

        <h2>إعدادات NLP العربية</h2>
        <table class="form-table" role="presentation">
            <?php
            $toggles = [
                'osl_nlp_stemming_enabled' => 'Light stemming',
                'osl_nlp_synonym_expansion_enabled' => 'Synonym expansion',
                'osl_nlp_aggressive_normalization_enabled' => 'Aggressive normalization',
                'osl_church_dictionary_boost_enabled' => 'Church dictionary boost',
                'osl_ai_phrase_enhancement_enabled' => 'AI phrase enhancement',
            ];
            foreach ($toggles as $option => $label) :
                ?>
                <tr>
                    <th scope="row"><?php echo esc_html($label); ?></th>
                    <td>
                        <input type="hidden" name="<?php echo esc_attr($option); ?>" value="<?php echo $option === 'osl_ai_phrase_enhancement_enabled' ? '0' : '0'; ?>">
                        <label><input type="checkbox" name="<?php echo esc_attr($option); ?>" value="1" <?php checked((int) get_option($option, $option === 'osl_ai_phrase_enhancement_enabled' ? 0 : 1), 1); ?> <?php disabled($option === 'osl_ai_phrase_enhancement_enabled'); ?>> مفعّل</label>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>

        <h2>المرشحات والقواعد</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="osl_max_candidates">أقصى عدد مرشحين</label></th>
                <td><input type="number" id="osl_max_candidates" name="osl_max_candidates" min="1" max="12" value="<?php echo esc_attr(get_option('osl_max_candidates', 12)); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_max_anchors">أقصى عدد روابط للمقال</label></th>
                <td><input type="number" id="osl_max_anchors" name="osl_max_anchors" min="1" max="3" value="<?php echo esc_attr(get_option('osl_max_anchors', 3)); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_minimum_confidence">أقل ثقة</label></th>
                <td><input type="number" step="0.01" min="0.45" max="1" id="osl_minimum_confidence" name="osl_minimum_confidence" value="<?php echo esc_attr(get_option('osl_minimum_confidence', 0.60)); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_forbidden_phrases">عبارات ممنوعة</label></th>
                <td><textarea id="osl_forbidden_phrases" name="osl_forbidden_phrases" rows="4" class="large-text"><?php echo esc_textarea(get_option('osl_forbidden_phrases', '')); ?></textarea></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_forbidden_urls">روابط ممنوعة</label></th>
                <td><textarea id="osl_forbidden_urls" name="osl_forbidden_urls" rows="4" class="large-text"><?php echo esc_textarea(get_option('osl_forbidden_urls', '')); ?></textarea></td>
            </tr>
        </table>

        <h2>AI</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="osl_ai_provider">Provider</label></th>
                <td><input class="regular-text" id="osl_ai_provider" name="osl_ai_provider" value="<?php echo esc_attr(get_option('osl_ai_provider', 'openai_compatible')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_ai_api_key">API Key</label></th>
                <td>
                    <input class="regular-text" type="password" id="osl_ai_api_key" name="osl_ai_api_key" value="" autocomplete="new-password" placeholder="<?php echo get_option('osl_ai_api_key', '') ? esc_attr('تم حفظ المفتاح - اتركه فارغًا للإبقاء عليه') : esc_attr('ضع مفتاح API هنا'); ?>">
                    <p class="description">لن يظهر المفتاح بعد الحفظ. عند إرسال فهرسة جديدة سيتم نقله إلى Laravel عبر الطلب الموقّع وتخزينه مشفّرًا.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_ai_base_url">Base URL</label></th>
                <td><input class="regular-text" type="url" id="osl_ai_base_url" name="osl_ai_base_url" value="<?php echo esc_attr(get_option('osl_ai_base_url', '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_ai_model">Model</label></th>
                <td><input class="regular-text" id="osl_ai_model" name="osl_ai_model" value="<?php echo esc_attr(get_option('osl_ai_model', '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_ai_fallback_models">Fallback models</label></th>
                <td>
                    <textarea class="large-text" id="osl_ai_fallback_models" name="osl_ai_fallback_models" rows="4" placeholder="gemini-3-flash-v2&#10;gemini-3-pro"><?php echo esc_textarea(get_option('osl_ai_fallback_models', '')); ?></textarea>
                    <p class="description">ضع موديل احتياطي في كل سطر، أو افصل بينها بفاصلة. إذا دخل الموديل الأساسي في cooldown سيجرب Laravel هذه الموديلات تلقائيا.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_daily_token_budget">Daily token budget</label></th>
                <td>
                    <input type="number" id="osl_daily_token_budget" name="osl_daily_token_budget" min="0" value="<?php echo esc_attr(get_option('osl_daily_token_budget', 0)); ?>">
                    <p class="description">0 = بدون حد يومي للتوكن.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_monthly_token_budget">Monthly token budget</label></th>
                <td>
                    <input type="number" id="osl_monthly_token_budget" name="osl_monthly_token_budget" min="0" value="<?php echo esc_attr(get_option('osl_monthly_token_budget', 0)); ?>">
                    <p class="description">0 = بدون حد شهري للتوكن.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Enforce token budgets</th>
                <td>
                    <input type="hidden" name="osl_enforce_token_budget" value="0">
                    <label><input type="checkbox" name="osl_enforce_token_budget" value="1" <?php checked((int) get_option('osl_enforce_token_budget', 0), 1); ?>> Stop AI requests when daily or monthly token budgets would be exceeded</label>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_ai_requests_per_minute">AI requests per minute</label></th>
                <td>
                    <input type="number" id="osl_ai_requests_per_minute" name="osl_ai_requests_per_minute" min="0" value="<?php echo esc_attr(get_option('osl_ai_requests_per_minute', 60)); ?>">
                    <p class="description">0 = بدون حد داخلي من Laravel. اتركه 60 أو أقل إذا كان مزود AI يفرض rate limit.</p>
                </td>
            </tr>
        </table>

        <?php submit_button('حفظ إعدادات المحرك الدلالي'); ?>
    </form>

    <form method="post" action="options.php" class="osl-panel">
        <?php settings_fields('osl_scope_settings'); ?>
        <h2>نطاق الصفحات والمقالات</h2>
        <?php
        $availablePostTypes = [];
        $postTypeObjects = get_post_types(['public' => true], 'objects');
        if (is_array($postTypeObjects)) {
            foreach ($postTypeObjects as $type => $object) {
                $type = sanitize_key((string) $type);
                if ($type === 'attachment') {
                    continue;
                }
                $availablePostTypes[$type] = (string) ($object->labels->name ?? $object->label ?? $type);
            }
        }
        $availablePostTypes = array_merge(['post' => 'المقالات', 'page' => 'الصفحات'], $availablePostTypes);
        $indexTypes = (array) get_option('osl_index_post_types', ['post']);
        $sourceTypes = (array) get_option('osl_link_source_post_types', ['post']);
        $targetTypes = (array) get_option('osl_link_target_post_types', ['post']);
        ?>
        <p>
            <strong>ما الذي يتم فهرسته من WordPress؟</strong><br>
            <?php foreach ($availablePostTypes as $type => $label) : ?>
                <label><input type="checkbox" name="osl_index_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, $indexTypes, true)); ?>> <?php echo esc_html((string) $label); ?></label><br>
            <?php endforeach; ?>
        </p>
        <p>
            <strong>أين يسمح النظام باقتراح روابط؟</strong><br>
            <?php foreach ($availablePostTypes as $type => $label) : ?>
                <label><input type="checkbox" name="osl_link_source_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, $sourceTypes, true)); ?>> داخل <?php echo esc_html((string) $label); ?></label><br>
            <?php endforeach; ?>
        </p>
        <p>
            <strong>ما نوع الأهداف المسموح الربط إليها؟</strong><br>
            <?php foreach ($availablePostTypes as $type => $label) : ?>
                <label><input type="checkbox" name="osl_link_target_post_types[]" value="<?php echo esc_attr((string) $type); ?>" <?php checked(in_array((string) $type, $targetTypes, true)); ?>> روابط إلى <?php echo esc_html((string) $label); ?></label><br>
            <?php endforeach; ?>
        </p>
        <?php submit_button('حفظ نطاق الصفحات والمقالات'); ?>
    </form>
</div>
