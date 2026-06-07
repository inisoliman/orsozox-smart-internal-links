<div class="wrap osl-wrap">
    <h1>Orsozox Smart Internal Links</h1>
    <p>إعدادات الاتصال الأساسية بين WordPress وLaravel AI Server. الإدراج التلقائي يظل مغلقًا حتى يراجعه المستخدم ويوافق عليه.</p>

    <form method="post" action="options.php">
        <?php settings_fields('osl_api_settings'); ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="osl_laravel_base_url">Laravel AI Server URL</label></th>
                <td><input class="regular-text" type="url" id="osl_laravel_base_url" name="osl_laravel_base_url" value="<?php echo esc_attr(get_option('osl_laravel_base_url', '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_site_id">Site ID</label></th>
                <td><input class="regular-text" type="text" id="osl_site_id" name="osl_site_id" value="<?php echo esc_attr(get_option('osl_site_id', '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_shared_secret">Shared Secret</label></th>
                <td><input class="regular-text" type="password" id="osl_shared_secret" name="osl_shared_secret" value="<?php echo esc_attr(get_option('osl_shared_secret', '')); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_batch_size">Batch Size</label></th>
                <td><input type="number" id="osl_batch_size" name="osl_batch_size" min="1" max="100" value="<?php echo esc_attr(get_option('osl_batch_size', 10)); ?>"></td>
            </tr>
            <tr>
                <th scope="row"><label for="osl_api_timeout">API Timeout</label></th>
                <td><input type="number" id="osl_api_timeout" name="osl_api_timeout" min="20" max="30" value="<?php echo esc_attr(get_option('osl_api_timeout', 20)); ?>"> seconds</td>
            </tr>
            <tr>
                <th scope="row">Safe Mode</th>
                <td>
                    <input type="hidden" name="osl_safe_mode_enabled" value="0">
                    <label><input type="checkbox" name="osl_safe_mode_enabled" value="1" <?php checked((int) get_option('osl_safe_mode_enabled', 1), 1); ?>> Enabled</label>
                </td>
            </tr>
        </table>

        <?php submit_button('حفظ الإعدادات'); ?>
    </form>
</div>
