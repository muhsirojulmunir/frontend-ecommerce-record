<?php

namespace App\Http\Controllers;

use App\Support\CatatAktivitas;
use App\Support\TrafficSourceDetector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class TrackingController extends Controller
{
    /**
     * Catat kunjungan harian unik (1x per orang per hari) setelah lolos verifikasi anti-bot browser JS.
     */
    public function recordHumanVisit(Request $request): JsonResponse
    {
        $ua = (string) $request->userAgent();
        if (TrafficSourceDetector::isBot($ua)) {
            return response()->json(['status' => 'ignored', 'reason' => 'bot']);
        }

        // Tolak otomasi browser (Selenium/Playwright/Puppeteer) & request tanpa layar nyata
        if ($request->boolean('webdriver') || (int) $request->input('screen_w', 0) <= 0 || (int) $request->input('screen_h', 0) <= 0) {
            return response()->json(['status' => 'ignored', 'reason' => 'automation']);
        }

        $user = Auth::user();
        if ($user && in_array($user->role ?? '', ['admin', 'super_admin'], true)) {
            return response()->json(['status' => 'ignored', 'reason' => 'admin']);
        }

        $visitorId = $request->cookie('record_vid');
        if (! is_string($visitorId) || ! preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $visitorId)) {
            $visitorId = (string) Str::uuid();
            Cookie::queue(cookie('record_vid', $visitorId, 60 * 24 * 365, '/', null, null, true, false, 'Lax'));
        }
        $request->attributes->set('record_vid', $visitorId);

        $today = now()->toDateString();
        if (
            ($request->hasSession() && $request->session()->get('record_visit_day') === $today)
            || $request->cookie('record_visit_day') === $today
        ) {
            return response()->json(['status' => 'already_recorded']);
        }

        $identityKey = $user
            ? ('u_' . $user->getKey())
            : ('g_' . md5($visitorId . '|' . $request->ip() . '|' . $ua));

        if ($request->hasSession()) {
            $request->session()->put('record_visit_day', $today);
        }
        Cookie::queue(cookie('record_visit_day', $today, 60 * 24, '/', null, null, true, false, 'Lax'));

        if (! Cache::add("daily_visit_{$today}_{$identityKey}", 1, now()->endOfDay())) {
            return response()->json(['status' => 'already_recorded']);
        }

        $sessionSource = $request->hasSession() ? $request->session()->get('record_traffic_source') : null;
        $clientRef     = trim((string) $request->input('client_referrer', ''));
        $source        = (is_array($sessionSource) && ! empty($sessionSource['channel']))
            ? $sessionSource
            : TrafficSourceDetector::detect($request, $clientRef);

        if ($request->hasSession() && ! is_array($sessionSource)) {
            $request->session()->put('record_traffic_source', $source);
        }

        $landingPage = (string) ($request->hasSession() ? $request->session()->get('record_landing_page') : '');
        if ($landingPage === '') {
            $landingPage = trim((string) $request->input('landing_page', '/')) ?: '/';
        }

        CatatAktivitas::tulisKunjungan($visitorId, $landingPage, $source, true);

        return response()->json([
            'status' => 'recorded',
            'source' => $source['channel'] ?? 'direct',
        ]);
    }

    /**
     * Catat durasi waktu pengunjung (dwell time) melihat seksi tertentu di website.
     * Menerima payload batch (array 'items' atau 'events') maupun single object.
     */
    public function recordSectionDwell(Request $request): JsonResponse
    {
        $rawEvents = $request->input('items') ?? $request->input('events') ?? $request->all();

        // Client Hints device info dikirim dari JS (brand/model HP Android asli)
        $clientDevice = $request->input('device', []);
        $clientBrand  = trim((string) ($clientDevice['brand']  ?? ''));
        $clientModel  = trim((string) ($clientDevice['model']  ?? ''));
        $clientPlatform = trim((string) ($clientDevice['platform'] ?? ''));

        // Jika single object (ada section atau section_id langsung di root)
        if (is_array($rawEvents) && (isset($rawEvents['section']) || isset($rawEvents['section_id']))) {
            $rawEvents = [$rawEvents];
        }

        if (! is_array($rawEvents)) {
            return response()->json(['status' => 'ignored', 'reason' => 'invalid_payload'], 400);
        }

        $recordedCount = 0;

        foreach ($rawEvents as $eventData) {
            if (! is_array($eventData)) {
                continue;
            }

            $sectionId    = trim((string) ($eventData['section'] ?? $eventData['section_id'] ?? ''));
            $sectionLabel = trim((string) ($eventData['label'] ?? $eventData['section_label'] ?? ''));
            $pageUrl      = trim((string) ($eventData['page'] ?? $eventData['page_url'] ?? ''));
            $pageName     = trim((string) ($eventData['page_name'] ?? ($pageUrl ?: 'Halaman Toko')));
            $duration     = (int) ($eventData['seconds'] ?? $eventData['duration_seconds'] ?? 0);

            // Filter validasi: id seksi wajib ada, durasi minimal 3 detik (anti-spam scroll cepat), dan maksimal 1 jam
            if ($sectionId === '' || $duration < 3 || $duration > 3600) {
                continue;
            }

            if ($sectionLabel === '') {
                $sectionLabel = ucwords(str_replace(['_', '-'], ' ', $sectionId));
            }

            // Format durasi agar ramah dibaca manusia
            if ($duration < 60) {
                $durationFormatted = $duration . ' detik';
            } else {
                $menit = floor($duration / 60);
                $detik = $duration % 60;
                $durationFormatted = $detik > 0 ? "{$menit}m {$detik}d" : "{$menit} menit";
            }

            $keterangan = "Pengunjung melihat seksi \"{$sectionLabel}\" di {$pageName} selama {$durationFormatted}";

            CatatAktivitas::tulis(
                grup: 'evaluasi_web',
                keterangan: $keterangan,
                subjek: null,
                properti: [
                    'section'            => $sectionId,
                    'section_id'         => $sectionId,
                    'label'              => $sectionLabel,
                    'section_label'      => $sectionLabel,
                    'page'               => $pageUrl,
                    'page_name'          => $pageName,
                    'page_url'           => $pageUrl,
                    'seconds'            => $duration,
                    'duration_seconds'   => $duration,
                    'duration_formatted' => $durationFormatted,
                ],
                peristiwa: 'dwell'
            );

            $recordedCount++;
        }

        return response()->json([
            'status'   => 'success',
            'recorded' => $recordedCount,
        ]);
    }

    /**
     * Catat klik tombol/tautan di Pop-up Trust (Shopee, TikTok Shop, Lanjut Belanja di Web, Produk).
     */
    public function recordTrustPopupClick(Request $request): JsonResponse
    {
        if (TrafficSourceDetector::isBot((string) $request->userAgent())) {
            return response()->json(['status' => 'ignored']);
        }

        $user = Auth::user();
        if ($user && in_array($user->role ?? '', ['admin', 'super_admin'], true)) {
            return response()->json(['status' => 'ignored']);
        }

        $action = (string) $request->input('action', '');
        $productName = trim((string) $request->input('product_name', ''));

        $descriptions = [
            'shopee'       => 'Klik Shopee Official dari Pop-up Trust',
            'tiktok'       => 'Klik TikTok Shop dari Pop-up Trust',
            'continue_web' => 'Klik Lanjut Belanja di Website dari Pop-up Trust',
            'product'      => 'Klik Produk dari Pop-up Trust' . ($productName !== '' ? ': ' . Str::limit($productName, 80) : ''),
        ];

        if (! isset($descriptions[$action])) {
            return response()->json(['status' => 'invalid'], 422);
        }

        CatatAktivitas::tulis(
            grup: 'trust_popup',
            keterangan: $descriptions[$action],
            subjek: null,
            properti: array_filter([
                'action'       => $action,
                'product_name' => $productName !== '' ? $productName : null,
            ]),
            peristiwa: $action
        );

        return response()->json(['status' => 'recorded']);
    }
}