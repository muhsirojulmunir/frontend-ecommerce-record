<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\CatatAktivitas;
use App\Services\PembatalanPesananService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    /**
     * Tampilkan daftar semua pesanan milik customer yang sedang login.
     */
    public function index()
    {
        $this->batalkanPesananKedaluwarsa(Auth::id());
        // "items.review" ikut dimuat supaya tanda "Belum Dinilai" bisa dihitung
        // tanpa menembak satu kueri per barang di setiap kartu pesanan.
        $orders = Auth::user()->orders()
            ->with(['items.product', 'items.review'])
            ->latest()
            ->paginate(10);
        return view('orders.index', compact('orders'));
    }

    /**
 * Halaman lacak pesanan: menampilkan pesanan milik customer yang sedang login beserta nomor resinya.
 */
    public function tracking()
    {
        $orders = Auth::user()->orders()
            ->with('items')
            ->latest()
            ->get();

        // Pesanan yang sudah punya resi ditempatkan lebih dulu agar mudah dicari
        $adaResi   = $orders->filter(fn ($o) => filled($o->tracking_number));
        $belumResi = $orders->reject(fn ($o) => filled($o->tracking_number));

        return view('orders.tracking', [
            'adaResi'   => $adaResi,
            'belumResi' => $belumResi,
            'total'     => $orders->count(),
        ]);
    }

    /**
     * Tampilkan detail satu pesanan berdasarkan nomor pesanan (dengan timeline tracking).
     */
    public function show($orderNumber)
    {
        $this->batalkanPesananKedaluwarsa(Auth::id(), $orderNumber);
        $order = Order::where('order_number', $orderNumber)
            ->where('user_id', Auth::id())
            // "items.review" ikut dimuat di sini supaya halaman tidak
            // menembak satu kueri per barang hanya untuk tahu mana yang
            // sudah dinilai.
            ->with(['items.product', 'items.productVariant', 'items.review'])
            ->firstOrFail();

        $order->load('returns');

        // Barang yang masih menunggu dinilai.
        $belumDinilai = $order->status === 'completed'
            ? $order->items->filter(fn ($item) => $item->review === null)
            : collect();

        // Kode referal ditampilkan pada pesanan yang sudah selesai.
        $referral = app(\App\Services\ReferralService::class);
        $pemilik  = Auth::user();

        $kodeReferal  = $pemilik->referral_code;
        $referalAktif = filled($kodeReferal) && $referral->punyaPesananSah($pemilik);

        return view('orders.show', compact('order', 'kodeReferal', 'referalAktif', 'belumDinilai'));
    }

    /**
     * AJAX: Ambil riwayat tracking real-time dari Biteship API.
     * Dipanggil via fetch() di halaman detail pesanan (Shopee-style inline tracking).
     */
    public function trackingStatus(string $orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        if (!$order->tracking_number) {
            return response()->json(['success' => false, 'message' => 'Nomor resi belum tersedia.']);
        }

        /*
         * Nomor yang dulu dikarang sistem sendiri saat pemesanan ke Biteship
         * gagal — berawalan "REC-" atau "REC0". Nomor itu tidak terdaftar di
         * kurir mana pun, jadi menanyakannya ke Biteship hanya membuang Rp 10
         * per percobaan dan tetap berujung gagal.
         */
        if (preg_match('/^(REC-|REC0|RTR-BITESHIP-)/i', trim($order->tracking_number))) {
            return response()->json([
                'success'         => true,
                'fallback'        => true,
                'tracking_number' => $order->tracking_number,
                'courier'         => $order->courier,
                'status'          => $order->status,
                'history'         => $this->generateFallbackHistory($order),
            ]);
        }

        $apiKey = config('services.biteship.api_key', env('BITESHIP_API_KEY'));
        if (!$apiKey) {
            return response()->json(['success' => false, 'message' => 'Layanan tracking belum dikonfigurasi.']);
        }

        /*
         * Jawaban disinggahkan beberapa menit.
         *
         * Tiap panggilan Tracking memotong saldo Biteship Rp 10, sementara
         * halaman detail pesanan memanggilnya setiap kali dibuka. Satu pembeli
         * yang menyegarkan halaman sepuluh kali berarti Rp 100 terbuang untuk
         * jawaban yang sama persis — kurir pun tidak memperbarui statusnya
         * setiap detik.
         */
        $kunciSinggah = 'lacak-pembeli:' . $order->tracking_number;

        if ($tersimpan = Cache::get($kunciSinggah)) {
            return response()->json($tersimpan);
        }

        $baseUrl   = rtrim((string) env('BITESHIP_API_URL', 'https://api.biteship.com/v1'), '/');
        $kodeKurir = $this->resolveBiteshipCourierCode($order->courier_code, $order->courier);

        try {
            $endpoint = $kodeKurir
                ? $baseUrl . '/trackings/' . urlencode($order->tracking_number) . '/couriers/' . urlencode($kodeKurir)
                : $baseUrl . '/trackings/' . urlencode($order->tracking_number);

            $response = Http::timeout(8)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json',
                ])
                ->get($endpoint);

            $data = $response->json();

            // Jika tracking waybill+kurir belum siap tapi biteship_order_id tersedia, ambil detail order Biteship
            if ((!$response->successful() || empty($data['success'])) && filled($order->biteship_order_id)) {
                $orderRes = Http::timeout(8)
                    ->withHeaders([
                        'Authorization' => 'Bearer ' . $apiKey,
                        'Content-Type'  => 'application/json',
                    ])
                    ->get($baseUrl . '/orders/' . urlencode($order->biteship_order_id));

                if ($orderRes->successful() && !empty($orderRes->json()['success'])) {
                    $orderData = $orderRes->json();
                    $data = [
                        'success'           => true,
                        'status'            => $orderData['status'] ?? $order->status,
                        'history'           => $orderData['courier']['history'] ?? ($orderData['history'] ?? []),
                        'origin'            => $orderData['origin'] ?? [],
                        'destination'       => $orderData['destination'] ?? [],
                        'link'              => $orderData['courier']['link'] ?? ($orderData['link'] ?? null),
                        'proof_of_delivery' => $orderData['destination']['proof_of_delivery'] ?? ($orderData['proof_of_delivery'] ?? []),
                        'courier'           => $orderData['courier'] ?? [],
                    ];
                    $response = $orderRes;
                }
            }

            if (!$response->successful() || empty($data['success'])) {
                // Fallback: tampilkan info statis berdasarkan status pesanan
                return response()->json([
                    'success'         => true,
                    'fallback'        => true,
                    'tracking_number' => $order->tracking_number,
                    'courier'         => $order->courier,
                    'status'          => $order->status,
                    'history'         => $this->generateFallbackHistory($order),
                ]);
            }

            // Normalisasi history dari Biteship (terbaru di atas agar history[0] selalu status terkini)
            $history = collect($data['history'] ?? [])
                ->map(fn ($h) => [
                    'time'        => $h['updated_at'] ?? $h['updated_time'] ?? $h['timestamp'] ?? null,
                    'status'      => $h['status'] ?? '',
                    'description' => $h['note'] ?? $h['description'] ?? '',
                    'location'    => $h['location'] ?? '',
                ])
                ->reverse()
                ->values()
                ->toArray();

            $liveStatus = $data['status'] ?? $data['courier']['status'] ?? $order->status;
            if ($liveStatus === 'delivered' && $order->delivered_at === null) {
                $order->delivered_at = now();
                $order->save();
            }

            $jawaban = [
                'success'           => true,
                'tracking_number'   => $order->tracking_number,
                'courier'           => $order->courier,
                'status'            => $liveStatus,
                'status_label'      => $data['courier']['status_description'] ?? null,
                'history'           => $history,
                'origin'            => $data['origin'] ?? [],
                'destination'       => $data['destination'] ?? [],
                'link'              => $data['link'] ?? $data['courier']['link'] ?? null,
                'foto_bukti'        => $data['proof_of_delivery']['link'] ?? $data['destination']['proof_of_delivery']['link'] ?? null,
                'penerima_nama'     => $data['proof_of_delivery']['recipient_name'] ?? $data['proof_of_delivery']['note'] ?? $data['destination']['proof_of_delivery']['note'] ?? null,
                'driver_name'       => $data['courier']['driver_name'] ?? $data['courier']['name'] ?? null,
                'driver_phone'      => $data['courier']['driver_phone'] ?? $data['courier']['phone'] ?? null,
                'driver_plate'      => $data['courier']['driver_plate_number'] ?? null,
                'delivered_at'      => $order->delivered_at?->toIso8601String(),
            ];

            // Hanya jawaban yang benar-benar dari Biteship yang disinggahkan.
            // Jawaban cadangan tidak, supaya begitu Biteship pulih pembeli
            // langsung melihat data yang sebenarnya.
            Cache::put($kunciSinggah, $jawaban, now()->addMinutes(5));

            return response()->json($jawaban);

        } catch (\Throwable $e) {
            Log::warning('Biteship tracking error: ' . $e->getMessage());

            return response()->json([
                'success'         => true,
                'fallback'        => true,
                'tracking_number' => $order->tracking_number,
                'courier'         => $order->courier,
                'status'          => $order->status,
                'history'         => $this->generateFallbackHistory($order),
            ]);
        }
    }

    private function resolveBiteshipCourierCode(?string $courierCode, ?string $courierName): ?string
    {
        if (filled($courierCode)) {
            $kode = strtolower(trim(explode(':', $courierCode)[0]));
            return match ($kode) {
                'gosend', 'go-send'           => 'gojek',
                'grabexpress', 'grab-express' => 'grab',
                'j&t', 'j & t'                => 'jnt',
                default                       => $kode !== '' ? $kode : null,
            };
        }

        if (blank($courierName)) {
            return null;
        }

        $bersih = strtolower(trim($courierName));
        $peta = [
            'jnt'       => ['j&t', 'jnt', 'j & t'],
            'jne'       => ['jne'],
            'sicepat'   => ['sicepat', 'si cepat'],
            'anteraja'  => ['anteraja', 'anter aja'],
            'pos'       => ['pos indonesia', 'pos ind', 'posind'],
            'tiki'      => ['tiki'],
            'ninja'     => ['ninja'],
            'lion'      => ['lion'],
            'idexpress' => ['id express', 'idexpress', 'ide'],
            'sap'       => ['sap'],
            'wahana'    => ['wahana'],
            'rpx'       => ['rpx'],
            'gojek'     => ['gojek', 'gosend', 'go-send'],
            'grab'      => ['grab'],
            'paxel'     => ['paxel'],
            'lalamove'  => ['lalamove'],
            'spx'       => ['spx', 'shopee express'],
        ];

        foreach ($peta as $kode => $kataKunci) {
            foreach ($kataKunci as $kata) {
                if (str_contains($bersih, $kata)) {
                    return $kode;
                }
            }
        }

        return null;
    }

    /**
     * Riwayat tracking statis berdasarkan status pesanan (fallback jika Biteship API tidak tersedia).
     */
    private function generateFallbackHistory(Order $order): array
    {
        $history = [];

        if ($order->created_at) {
            $history[] = ['time' => $order->created_at->toIso8601String(), 'status' => 'order_placed', 'description' => 'Pesanan berhasil dibuat.', 'location' => 'Toko RECORD'];
        }
        if ($order->payment_status === 'paid') {
            $history[] = ['time' => ($order->updated_at ?? $order->created_at)->toIso8601String(), 'status' => 'payment_confirmed', 'description' => 'Pembayaran telah dikonfirmasi.', 'location' => 'Toko RECORD'];
        }
        if (in_array($order->status, ['processing', 'shipped', 'completed'])) {
            $history[] = ['time' => ($order->updated_at ?? $order->created_at)->toIso8601String(), 'status' => 'processing', 'description' => 'Pesanan sedang dikemas oleh penjual.', 'location' => 'Surabaya'];
        }
        if (in_array($order->status, ['shipped', 'completed'])) {
            $history[] = ['time' => ($order->updated_at ?? $order->created_at)->toIso8601String(), 'status' => 'on_delivery', 'description' => 'Paket diserahkan ke kurir ' . $order->courier . ' dan sedang dalam perjalanan.', 'location' => 'Surabaya'];
        }
        if ($order->status === 'completed') {
            $addr = $order->shipping_address;
            $history[] = ['time' => ($order->completed_at ?? $order->updated_at)->toIso8601String(), 'status' => 'delivered', 'description' => 'Paket telah diterima oleh penerima.', 'location' => ($addr['city'] ?? 'Tujuan')];
        }

        return array_reverse($history); // Terbaru di atas
    }

    /**
     * Invoice pesanan. Hanya terbit setelah pembayaran lunas, sebab invoice
     * merupakan bukti pembayaran — bukan sekadar rincian pesanan.
     */
    public function invoice(Request $request, $orderNumber)
    {
        $order = Order::where(function ($q) use ($orderNumber) {
            if (is_numeric($orderNumber)) {
                $q->where('id', $orderNumber)->orWhere('order_number', $orderNumber);
            } else {
                $q->where('order_number', $orderNumber);
            }
        })
        ->with(['items.product', 'items.productVariant', 'user'])
        ->firstOrFail();

        if (Auth::check() && !Auth::user()->is_admin && $order->user_id !== Auth::id() && !$request->hasValidSignature()) {
            abort(403, 'Anda tidak memiliki akses ke invoice ini.');
        }

        if (blank($order->invoice_number)) {
            return redirect()
                ->route('orders.show', $order->order_number)
                ->with('error', 'Invoice baru terbit setelah pembayaran kami terima.');
        }

        return view('orders.invoice', compact('order'));
    }

    /**
     * Konfirmasi pesanan telah diterima customer (shipped -> completed).
     */
    public function confirm($orderNumber)
    {
        $order = Order::where('order_number', $orderNumber)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        /*
         * Kelunasan diperiksa terpisah dari status pengiriman.
         *
         * Menyelesaikan pesanan membuka pengajuan pengembalian dan menjadi
         * dasar keabsahan kode referal. Bersandar pada status "processing"
         * saja berarti menganggap status itu selalu berarti sudah dibayar —
         * anggapan yang benar hari ini, tetapi tidak dijamin oleh apa pun.
         */
        if ($order->payment_status !== 'paid') {
            return redirect()->back()->with('error',
                'Pesanan ini belum tercatat lunas, jadi belum bisa diselesaikan.');
        }

        if (in_array($order->status, ['shipped', 'processing'])) {
            $order->status = 'completed';
            // Dicatat supaya batas waktu pengajuan pengembalian punya
            // patokan yang tidak ikut bergeser saat baris pesanan disentuh.
            $order->completed_at = now();
            $order->save();

            return redirect()->back()->with('success', 'Terima kasih! Pesanan Anda telah dikonfirmasi selesai.');
        }

        return redirect()->back()->with('error', 'Pesanan belum dapat dikonfirmasi.');
    }

    /**
     * Batalkan pesanan milik customer jika masih dalam status pending & unpaid.
     * Pembeli wajib memilih alasan pembatalan agar toko bisa menindaklanjutinya.
     */
    public function cancel(Request $request, $orderNumber)
    {
        $pilihan      = config('alasan-batal.pilihan', []);
        $wajibJelas   = config('alasan-batal.wajib_penjelasan');

        $data = $request->validate([
            'alasan'      => ['required', Rule::in(array_keys($pilihan))],
            'penjelasan'  => [
                // Penjelasan hanya wajib bila pembeli memilih "Alasan lain"
                Rule::requiredIf(fn () => $request->input('alasan') === $wajibJelas),
                'nullable', 'string', 'max:500',
            ],
        ], [
            'alasan.required'     => 'Silakan pilih dulu alasan pembatalannya.',
            'alasan.in'           => 'Alasan yang dipilih tidak dikenali.',
            'penjelasan.required' => 'Mohon jelaskan sedikit alasan pembatalanmu.',
            'penjelasan.max'      => 'Penjelasan maksimal 500 karakter.',
        ]);

        $order = Order::where('order_number', $orderNumber)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        // Jalurnya ditentukan oleh sudah atau belumnya pengiriman diatur — bukan oleh sudah atau belumnya d...
        $pembatalan = app(PembatalanPesananService::class);
        $alasan     = $pilihan[$data['alasan']];
        $penjelasan = $data['penjelasan'] ?? null;

        switch ($pembatalan->jalur($order)) {
            case PembatalanPesananService::LANGSUNG_TANPA_DANA:
                $pembatalan->batalkan($order, $alasan, $penjelasan);

                return redirect()->route('orders.index')
                    ->with('success', 'Pesanan berhasil dibatalkan. '
                        . 'Terima kasih sudah memberi tahu alasannya.');

            case PembatalanPesananService::LANGSUNG_REFUND:
                $nominal = (float) $order->grand_total;
                $pembatalan->batalkan($order, $alasan, $penjelasan);

                return redirect()->route('orders.index')
                    ->with('success', 'Pesanan berhasil dibatalkan. Dana sebesar Rp '
                        . number_format($nominal, 0, ',', '.')
                        . ' sudah kami kembalikan ke saldo R_Pay-mu.');

            case PembatalanPesananService::LEWAT_PENGEMBALIAN:
                return back()->with('error',
                    'Barangmu sudah diserahkan ke kurir, jadi pesanannya tidak bisa dibatalkan lagi. '
                    . 'Silakan ajukan pengembalian setelah paketnya sampai — dananya tetap kami '
                    . 'kembalikan penuh bila pengajuanmu disetujui.');

            default:
                return back()->with('error', $order->status === 'completed'
                    ? 'Pesanan yang sudah selesai tidak bisa dibatalkan. '
                        . 'Kalau ada masalah dengan barangnya, ajukan pengembalian.'
                    : 'Pesanan ini sudah dibatalkan sebelumnya.');
        }
    }

    /**
     * Unduh berkas invoice resmi berformat PDF.
     */
    public function downloadInvoice(Request $request, $orderNumber)
    {
        $order = Order::where(function ($q) use ($orderNumber) {
            if (is_numeric($orderNumber)) {
                $q->where('id', $orderNumber)->orWhere('order_number', $orderNumber);
            } else {
                $q->where('order_number', $orderNumber);
            }
        })
        ->with(['items.product', 'items.productVariant', 'user'])
        ->firstOrFail();

        if (Auth::check() && !Auth::user()->is_admin && $order->user_id !== Auth::id() && !$request->hasValidSignature()) {
            abort(403, 'Anda tidak memiliki akses ke invoice ini.');
        }

        $filename = 'Invoice-' . ($order->invoice_number ?: $order->order_number) . '.pdf';

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.invoice', ['order' => $order])
                ->setPaper('a4', 'portrait')
                ->setOption(['isRemoteEnabled' => true, 'isHtml5ParserEnabled' => true]);
            return $pdf->download($filename);
        }

        if (app()->bound('dompdf.wrapper')) {
            $pdf = app('dompdf.wrapper')->loadView('pdf.invoice', ['order' => $order])
                ->setPaper('a4', 'portrait');
            return $pdf->download($filename);
        }

        return view('orders.invoice', compact('order'));
    }

    /**
     * Otomatis membatalkan pesanan milik customer ini jika sudah melewati batas waktu 24 jam.
     */
    /**
     * Masukkan kembali barang dari pesanan yang dibatalkan ke keranjang belanja untuk checkout ulang.
     */
    public function reorder(Request $request, string $orderNumber)
    {
        $order = Order::with(['items.product', 'items.productVariant', 'items.variant'])
            ->where('user_id', Auth::id())
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        $cartService = app(\App\Services\CartService::class);
        $addedCount = 0;

        foreach ($order->items as $item) {
            if ($item->product && $item->product->stock > 0) {
                $variant = $item->productVariant ?: ($item->variant ?? null);
                $maxStock = $variant ? (int) $variant->stock : (int) $item->product->stock;
                $qty = min((int) $item->quantity, $maxStock);
                if ($qty > 0) {
                    $cartService->addItem($item->product, $variant, $qty);
                    $addedCount++;
                }
            }
        }

        if ($addedCount > 0) {
            return redirect()->route('cart.index')
                ->with('success', 'Produk dari pesanan sebelumnya berhasil dimasukkan ke keranjang belanja. Silakan lakukan checkout.');
        }

        return redirect()->back()
            ->with('error', 'Maaf, stok produk dari pesanan ini sedang habis.');
    }

    private function batalkanPesananKedaluwarsa(int $userId, ?string $orderNumber = null): void
    {
        try {
            $query = Order::where('user_id', $userId)
                ->where('status', 'pending')
                ->where('is_fake', false)
                ->where('created_at', '<=', now()->subHours(24))
                ->where(function ($q) {
                    $q->whereIn('payment_status', ['unpaid', 'failed'])
                      ->orWhere(function ($q2) {
                          $q2->where('payment_status', 'unpaid')
                             ->whereNull('payment_proof');
                      });
                })
                ->where('payment_status', '!=', 'pending_verification');

            if ($orderNumber) {
                $query->where('order_number', $orderNumber);
            }

            $expiredOrders = $query->get();

            if ($expiredOrders->isNotEmpty()) {
                $pembatalan = app(PembatalanPesananService::class);
                foreach ($expiredOrders as $expOrder) {
                    $pembatalan->batalkan(
                        $expOrder,
                        'Waktu pembayaran telah habis (Kedaluwarsa)',
                        'Sistem otomatis membatalkan pesanan karena telah melewati batas waktu pembayaran 24 jam.'
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::error('Auto-cancel on-the-fly error: ' . $e->getMessage());
        }
    }
}
