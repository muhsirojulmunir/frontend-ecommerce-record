<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Mendeteksi sumber kunjungan (Instagram, Facebook, Meta Ads, Google, TikTok, Direct, dll.)
 * serta menyaring bot/crawler agar tidak masuk ke hitungan pengunjung manusia.
 */
class TrafficSourceDetector
{
    /**
     * Cek apakah User-Agent terindikasi bot, crawler, scraper, atau otomasi.
     */
    public static function isBot(?string $userAgent): bool
    {
        $ua = trim((string) $userAgent);
        if ($ua === '') {
            return true;
        }

        return (bool) preg_match(
            '/(bot|crawl|spider|slurp|facebookexternalhit|meta-externalagent|meta-externalfetcher|facebookcatalog|adsbot|mediapartners-google|apis-google|whatsapp|telegrambot|discordbot|applebot|bingpreview|petalbot|yandex|bytespider|gptbot|claudebot|oai-searchbot|perplexitybot|semrush|ahrefs|mj12bot|curl\/|wget\/|python-requests|python-urllib|go-http-client|axios\/|node-fetch|scrapy|postman|insomnia|uptime|headless|phantomjs|selenium|webdriver|playwright|puppeteer|lighthouse)/i',
            $ua
        );
    }

    /**
     * Deteksi asal traffic pengunjung berdasarkan UTM, Click ID, In-App Browser UA, dan Referer.
     *
     * @return array{channel:string,label:string,medium:?string,campaign:?string,referer:?string,is_ad:bool}
     */
    public static function detect(Request $request, ?string $clientReferrer = null): array
    {
        $ua        = (string) $request->userAgent();
        $referer   = trim((string) ($request->headers->get('referer') ?: $clientReferrer ?: ''));
        $utmSource = strtolower(trim((string) $request->query('utm_source', '')));
        $utmMedium = strtolower(trim((string) $request->query('utm_medium', '')));
        $utmCamp   = trim((string) $request->query('utm_campaign', ''));

        $hasFbclid = $request->query->has('fbclid');
        $hasGclid  = $request->query->has('gclid') || $request->query->has('gad_source');
        $hasTtclid = $request->query->has('ttclid');

        $isPaidMedium = $utmMedium !== '' && preg_match('/(cpc|ppc|paid|ads|ad|meta|fbads|igads)/i', $utmMedium);

        // Abaikan referer internal (navigasi antar halaman di domain toko sendiri)
        $refHost = self::extractExternalHost($referer, $request->getHost());

        // 1. Prioritas tertinggi: UTM Source eksplisit (misal dari Meta Ads Manager / Bio Link)
        if ($utmSource !== '') {
            $isAd = $isPaidMedium || $hasFbclid || $hasGclid || $hasTtclid;

            if (in_array($utmSource, ['ig', 'instagram', 'ig_ads', 'instagram_ads'], true) || str_contains($utmSource, 'instagram')) {
                return self::result('instagram', $isAd ? 'Instagram (Meta Ads)' : 'Instagram', $utmMedium ?: ($isAd ? 'paid_social' : 'social'), $utmCamp, $refHost, $isAd);
            }
            if (in_array($utmSource, ['fb', 'facebook', 'fb_ads', 'facebook_ads', 'meta'], true) || str_contains($utmSource, 'facebook')) {
                return self::result('facebook', $isAd ? 'Facebook (Meta Ads)' : 'Facebook', $utmMedium ?: ($isAd ? 'paid_social' : 'social'), $utmCamp, $refHost, $isAd);
            }
            if (in_array($utmSource, ['google', 'gads', 'adwords', 'google_ads'], true)) {
                return self::result('google', $isAd ? 'Google Ads' : 'Google Search', $utmMedium ?: ($isAd ? 'cpc' : 'organic'), $utmCamp, $refHost, $isAd);
            }
            if (in_array($utmSource, ['tiktok', 'tt', 'tiktok_ads'], true)) {
                return self::result('tiktok', $isAd ? 'TikTok Ads' : 'TikTok', $utmMedium ?: ($isAd ? 'paid_social' : 'social'), $utmCamp, $refHost, $isAd);
            }
            if (in_array($utmSource, ['wa', 'whatsapp'], true)) {
                return self::result('whatsapp', 'WhatsApp', $utmMedium ?: 'chat', $utmCamp, $refHost, $isAd);
            }
            if (in_array($utmSource, ['yt', 'youtube'], true)) {
                return self::result('youtube', 'YouTube', $utmMedium ?: 'video', $utmCamp, $refHost, $isAd);
            }

            $cleanChannel = preg_replace('/[^a-z0-9_]+/', '_', $utmSource) ?: 'other';
            return self::result($cleanChannel, ucfirst(str_replace(['_', '-'], ' ', $utmSource)), $utmMedium ?: 'utm', $utmCamp, $refHost, $isAd);
        }

        // 2. Click ID iklan otomatis tanpa UTM (fbclid / gclid / ttclid)
        if ($hasFbclid) {
            if (self::isInstagramUa($ua) || ($refHost && str_contains($refHost, 'instagram'))) {
                return self::result('instagram', 'Instagram (Meta Ads)', 'paid_social', $utmCamp, $refHost, true);
            }
            if (self::isFacebookUa($ua) || ($refHost && (str_contains($refHost, 'facebook') || str_contains($refHost, 'fb.')))) {
                return self::result('facebook', 'Facebook (Meta Ads)', 'paid_social', $utmCamp, $refHost, true);
            }
            return self::result('meta_ads', 'Meta Ads (IG / FB)', 'paid_social', $utmCamp, $refHost, true);
        }

        if ($hasGclid) {
            return self::result('google', 'Google Ads', 'cpc', $utmCamp, $refHost, true);
        }

        if ($hasTtclid) {
            return self::result('tiktok', 'TikTok Ads', 'paid_social', $utmCamp, $refHost, true);
        }

        // 3. In-App Browser User-Agent (IG / FB / TikTok di HP sering strip HTTP Referer)
        if (self::isInstagramUa($ua)) {
            return self::result('instagram', 'Instagram', 'social', $utmCamp, $refHost, false);
        }
        if (self::isFacebookUa($ua)) {
            return self::result('facebook', 'Facebook', 'social', $utmCamp, $refHost, false);
        }
        if (preg_match('/(BytedanceWebview|musical_ly|TikTok)/i', $ua)) {
            return self::result('tiktok', 'TikTok', 'social', $utmCamp, $refHost, false);
        }

        // 4. HTTP Referer dari domain eksternal
        if ($refHost !== null) {
            if (str_contains($refHost, 'instagram.com')) {
                return self::result('instagram', 'Instagram', 'social', $utmCamp, $refHost, false);
            }
            if (str_contains($refHost, 'facebook.com') || str_contains($refHost, 'fb.com') || str_contains($refHost, 'messenger.com')) {
                return self::result('facebook', 'Facebook', 'social', $utmCamp, $refHost, false);
            }
            if (preg_match('/(^|\.)google\.[a-z.]+$/i', $refHost)) {
                return self::result('google', 'Google Search', 'organic', $utmCamp, $refHost, false);
            }
            if (str_contains($refHost, 'tiktok.com')) {
                return self::result('tiktok', 'TikTok', 'social', $utmCamp, $refHost, false);
            }
            if (str_contains($refHost, 'youtube.com') || str_contains($refHost, 'youtu.be')) {
                return self::result('youtube', 'YouTube', 'social', $utmCamp, $refHost, false);
            }
            if (str_contains($refHost, 'whatsapp.com') || str_contains($refHost, 'wa.me')) {
                return self::result('whatsapp', 'WhatsApp', 'chat', $utmCamp, $refHost, false);
            }
            if ($refHost === 't.co' || str_contains($refHost, 'twitter.com') || str_contains($refHost, 'x.com')) {
                return self::result('twitter', 'X (Twitter)', 'social', $utmCamp, $refHost, false);
            }
            if (str_contains($refHost, 'bing.com') || str_contains($refHost, 'yahoo.') || str_contains($refHost, 'duckduckgo.com')) {
                return self::result('search_engine', 'Mesin Pencari (' . $refHost . ')', 'organic', $utmCamp, $refHost, false);
            }

            return self::result('referral', $refHost, 'referral', $utmCamp, $refHost, false);
        }

        // 5. Tidak ada sinyal eksternal -> Direct
        return self::result('direct', 'Direct / Langsung', 'direct', $utmCamp, null, false);
    }

    private static function isInstagramUa(string $ua): bool
    {
        return (bool) preg_match('/Instagram/i', $ua);
    }

    private static function isFacebookUa(string $ua): bool
    {
        return (bool) preg_match('/(FBAN|FBAV|FB_IAB|FBIOS)/i', $ua);
    }

    private static function extractExternalHost(string $referer, string $currentHost): ?string
    {
        if ($referer === '') {
            return null;
        }
        $parsedHost = strtolower((string) parse_url($referer, PHP_URL_HOST));
        if ($parsedHost === '') {
            return null;
        }
        $normalizedCurrent = preg_replace('/^www\./', '', strtolower($currentHost));
        $normalizedRef     = preg_replace('/^www\./', '', $parsedHost);

        if ($normalizedRef === $normalizedCurrent || str_ends_with($normalizedRef, '.' . $normalizedCurrent)) {
            return null;
        }

        return $normalizedRef;
    }

    private static function result(
        string $channel,
        string $label,
        ?string $medium,
        string $campaign,
        ?string $referer,
        bool $isAd
    ): array {
        return array_filter([
            'channel'  => $channel,
            'label'    => $label,
            'medium'   => $medium,
            'campaign' => $campaign !== '' ? mb_substr($campaign, 0, 100) : null,
            'referer'  => $referer,
            'is_ad'    => $isAd,
        ], fn ($v) => $v !== null);
    }
}
