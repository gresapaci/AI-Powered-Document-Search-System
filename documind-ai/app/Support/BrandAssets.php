<?php

namespace App\Support;

class BrandAssets
{
    /**
     * Absolute HTTPS-friendly URL of the logo for email clients. Built from
     * APP_URL (not the request) so it is correct inside queued jobs.
     */
    public static function emailLogoUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/images/documind-logo-email.png';
    }
}
