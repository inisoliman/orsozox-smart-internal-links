<?php

namespace Orsozox\SmartLinks\Support;

class Logger
{
    public static function write(string $message, array $context = []): void
    {
        $logs = get_option('osl_local_logs', []);

        if (! is_array($logs)) {
            $logs = [];
        }

        array_unshift($logs, [
            'time' => current_time('mysql'),
            'message' => sanitize_text_field($message),
            'context' => $context,
        ]);

        update_option('osl_local_logs', array_slice($logs, 0, 50), false);
    }
}

