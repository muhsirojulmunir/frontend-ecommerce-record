<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class VoucherController extends Controller
{
    public function __construct(
        private CartService $cart,
    ) {
    }

    /**
     * Klaim voucher kampanye dari halaman produk (berlaku untuk tamu & user login).
     * Disimpan di session dan cookie agar terbawa otomatis saat tamu login/daftar di checkout.
     */
    public function klaim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode'      => 'required|string|max:50',
            'device_id' => 'nullable|string|max:64',
        ]);

        $kode = strtoupper(trim($data['kode']));
        $voucher = Voucher::with(['category', 'excludedCategory'])->where('code', $kode)->first();

        if (! $voucher || ! $voucher->isPromo()) {
            return response()->json([
                'ok'    => false,
                'pesan' => 'Voucher kampanye tidak ditemukan atau sudah berakhir.',
            ], 404);
        }

        $deviceId = $request->input('device_id') ?? $request->header('X-Device-Id');
        $validation = $voucher->validateForUsage(auth()->id(), $deviceId);
        if (! $validation['valid']) {
            return response()->json([
                'ok'    => false,
                'pesan' => $validation['message'],
            ], 422);
        }

        session(['claimed_voucher_code' => $voucher->code]);
        Cookie::queue('record_claimed_voucher', $voucher->code, 60 * 24 * 7);

        return response()->json([
            'ok'            => true,
            'kode'          => $voucher->code,
            'discount_type' => $voucher->discount_type ?? 'fixed',
            'nominal'       => (int) $voucher->amount,
            'pesan'         => $voucher->isFreeShipping()
                ? 'Voucher Gratis Ongkir s/d ' . $voucher->formatted_amount . ' berhasil diklaim! Otomatis terpasang saat checkout.'
                : 'Voucher ' . $voucher->code . ' (' . $voucher->formatted_amount . ') berhasil diklaim!',
        ]);
    }

    public function periksa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode'      => 'required|string|max:50',
            'device_id' => 'nullable|string|max:64',
        ]);

        $kode = strtoupper(trim($data['kode']));
        $voucher = Voucher::with(['category', 'excludedCategory'])->where('code', $kode)->first();

        if (! $voucher) {
            return response()->json([
                'sah'    => false,
                'alasan' => 'Kode voucher tidak ditemukan.',
            ]);
        }

        $userId   = auth()->id();
        $deviceId = $request->input('device_id') ?? $request->query('device_id') ?? $request->header('X-Device-Id');

        $validation = $voucher->validateForUsage($userId, $deviceId);
        if (! $validation['valid']) {
            return response()->json([
                'sah'    => false,
                'alasan' => $validation['message'],
            ]);
        }

        if ($voucher->used_by && auth()->check() && $voucher->used_by !== auth()->id()) {
            return response()->json([
                'sah'    => false,
                'alasan' => 'Kode voucher ini milik akun pengguna lain.',
            ]);
        }

        $itemsTerpilih = $this->cart->itemTerpilih();
        if ($itemsTerpilih->isEmpty()) {
            return response()->json([
                'sah'    => false,
                'alasan' => 'Keranjang kosong atau belum ada produk yang dipilih.',
            ]);
        }

        $keranjang = $this->cart->getCart();
        $subtotal = (float) ($keranjang?->total_terpilih ?? 0);

        if ($subtotal <= 0) {
            return response()->json([
                'sah'    => false,
                'alasan' => 'Subtotal belanja tidak valid.',
            ]);
        }

        // Pemeriksaan kategori voucher (khusus 1 kategori ATAU mengecualikan kategori tertentu)
        $eligibleItems = $itemsTerpilih;

        if ($voucher->excluded_category_id) {
            $eligibleItems = $itemsTerpilih->filter(function ($item) use ($voucher) {
                return (int) $item->product?->category_id !== (int) $voucher->excluded_category_id;
            });

            if ($eligibleItems->isEmpty()) {
                $namaDikecualikan = $voucher->excludedCategory ? $voucher->excludedCategory->name : 'kategori yang dikecualikan';
                return response()->json([
                    'sah'    => false,
                    'alasan' => "Voucher ini tidak berlaku untuk produk kategori {$namaDikecualikan}. Tambahkan produk kategori lain jika ingin menggunakan voucher ini.",
                ]);
            }
        } elseif ($voucher->category_id) {
            $eligibleItems = $itemsTerpilih->filter(function ($item) use ($voucher) {
                return (int) $item->product?->category_id === (int) $voucher->category_id;
            });

            if ($eligibleItems->isEmpty()) {
                $namaKategori = $voucher->category ? $voucher->category->name : 'kategori khusus';
                return response()->json([
                    'sah'    => false,
                    'alasan' => "Voucher ini hanya berlaku untuk produk dalam kategori {$namaKategori}.",
                ]);
            }
        }

        if ($voucher->isFreeShipping()) {
            $potongan = 0; // Dihitung dinamis di checkout berdasarkan ongkir kurir terpilih
            $pesan = 'Voucher Gratis Ongkir ' . $voucher->code . ' aktif! Potongan ongkir s/d Rp ' . number_format($voucher->amount, 0, ',', '.');
            if ($voucher->excludedCategory) {
                $pesan .= ' (tetap berlaku bila ada produk selain ' . $voucher->excludedCategory->name . ')';
            }
            $pesan .= '.';
        } elseif ($voucher->category_id || $voucher->excluded_category_id) {
            $subtotalKategori = (float) $eligibleItems->sum(fn ($item) => (float) $item->subtotal);
            $potongan = min((float) $voucher->amount, $subtotalKategori);
            $pesan = 'Voucher ' . $voucher->code . ' berhasil digunakan! Hemat Rp ' . number_format($potongan, 0, ',', '.');
        } else {
            // Voucher universal (semua kategori)
            $potongan = min((float) $voucher->amount, $subtotal);
            $pesan = 'Voucher berhasil digunakan! Hemat Rp ' . number_format($potongan, 0, ',', '.');
        }

        return response()->json([
            'sah'               => true,
            'kode'              => $voucher->code,
            'discount_type'     => $voucher->discount_type ?? 'fixed',
            'nominal'           => (int) $voucher->amount,
            'diskon'            => $potongan,
            'category_id'       => $voucher->category_id,
            'excluded_category_id' => $voucher->excluded_category_id,
            'category_name'     => $voucher->category?->name ?? ($voucher->excludedCategory ? 'Kecuali ' . $voucher->excludedCategory->name : 'Semua Produk'),
            'formatted_nominal' => 'Rp ' . number_format($voucher->amount, 0, ',', '.'),
            'formatted_diskon'  => 'Rp ' . number_format($potongan, 0, ',', '.'),
            'pesan'             => $pesan,
        ]);
    }
}