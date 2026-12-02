<?php

namespace App\Http\Middleware;

use App\Support\CatatAktivitas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat kunjungan pengunjung (User / Tamu) maksimal 1 kali per orang per hari.
 * Membuka banyak menu/halaman di hari yang sama tidak akan menambah hitungan.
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
            $this->recordIfFirstVisitToday($request);
        } catch (\Throwable) {
            // Jangan sampai kegagalan tracking mengganggu pengalaman pengunjung.
        }

        return $next($request);
    }

    private function recordIfFirstVisitToday(Request $request): void
    {
        if (! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()) {
            return;
        }

        if ($request->is(self::EXCLUDED_PATTERNS)) {
            return;
        }

        $ua = (string) $request->userAgent();
        if ($ua === '' || preg_match('/(bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegrambot|curl\/|wget\/|python-requests|postman|uptime|headless|lighthouse|semrush|ahrefs|bytespider|gptbot|claudebot)/i', $ua)) {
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

        $today = now()->toDateString();

        // Jika di sesi atau cookie browser sudah tercatat berkunjung hari ini, cukup catat 1x saja.
        if ($request->session()->get('record_visit_day') === $today || $request->cookie('record_visit_day') === $today) {
            return;
        }

        $identityKey = $user
            ? ('u_' . $user->getKey())
            : ('g_' . md5($visitorId . '|' . $request->ip() . '|' . $ua));

        $request->session()->put('record_visit_day', $today);
        Cookie::queue(cookie('record_visit_day', $today, 60 * 24, '/', null, null, true, false, 'Lax'));

        if (! Cache::add("daily_visit_{$today}_{$identityKey}", 1, now()->endOfDay())) {
            return;
        }

        CatatAktivitas::tulisKunjungan($visitorId, $request->path());
    }
}
