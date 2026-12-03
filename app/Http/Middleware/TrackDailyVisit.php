<?php

namespace App\Http\Middleware;

use App\Support\TrafficSourceDetector;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menangkap identitas visitor & sumber kedatangan (IG, FB, Meta Ads, Google, TikTok, Direct)
 * pada request halaman pertama. Pencatatan DB dilakukan oleh verifikasi JS (/track/visit)
 * agar bot/crawler tanpa JavaScript tidak terhitung sebagai pengunjung.
 */
class TrackDailyVisit
{
    private const EXCLUDED_PATTERNS = [
        'up',
        'token-sesi',
        'geocode',
        'geocode/*',
        'kode-pos',
        'referal/*',
        'voucher/*',
        'game/*',
        'orders/*/tracking-status',
        'checkout/*/status',
        'track/*',
        'storage/*',
        'build/*',
        'favicon*',
        'robots.txt',
        'sitemap.xml',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->captureAttribution($request);
        } catch (\Throwable) {
            // Jangan sampai kegagalan tracking mengganggu pengalaman pengunjung.
        }

        return $next($request);
    }

    private function captureAttribution(Request $request): void
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return;
        }

        if ($request->is(self::EXCLUDED_PATTERNS)) {
            return;
        }

        if (TrafficSourceDetector::isBot($request->userAgent())) {
            return;
        }

        $user = Auth::user();
        if ($user && in_array($user->role ?? '', ['admin', 'super_admin'], true)) {
            return;
        }

        $visitorId = $request->cookie('record_vid');
        if (! is_string($visitorId) || ! preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $visitorId)) {
            $visitorId = (string) Str::uuid();
            Cookie::queue(cookie('record_vid', $visitorId, 60 * 24 * 365, '/', null, null, true, false, 'Lax'));
        }
        $request->attributes->set('record_vid', $visitorId);

        if (! $request->hasSession()) {
            return;
        }

        $detected = TrafficSourceDetector::detect($request);
        $existing = $request->session()->get('record_traffic_source');

        // Simpan sumber pertama kali masuk, atau perbarui jika masuk lagi lewat link eksternal / iklan baru
        if (! is_array($existing) || (($detected['channel'] ?? 'direct') !== 'direct')) {
            $request->session()->put('record_traffic_source', $detected);
            $path = '/' . ltrim($request->path(), '/');
            $request->session()->put('record_landing_page', $path === '//' ? '/' : $path);
            Cookie::queue(cookie('record_src', json_encode($detected), 60 * 24 * 7, '/', null, null, true, false, 'Lax'));
        } elseif (! $request->cookie('record_src')) {
            Cookie::queue(cookie('record_src', json_encode($existing), 60 * 24 * 7, '/', null, null, true, false, 'Lax'));
        }
    }
}
