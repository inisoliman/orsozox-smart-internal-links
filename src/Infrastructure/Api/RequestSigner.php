<?php

namespace Orsozox\SmartLinks\Infrastructure\Api;

class RequestSigner
{
    public function headers(string $body): array
    {
        $siteId = (string) get_option('osl_site_id', '');
        $secret = (string) get_option('osl_shared_secret', '');
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $siteId . '|' . $timestamp . '|' . $body, $secret);

        return [
            'Content-Type' => 'application/json',
            'X-OSL-Site-ID' => $siteId,
            'X-OSL-Timestamp' => $timestamp,
            'X-OSL-Signature' => $signature,
        ];
    }
}

