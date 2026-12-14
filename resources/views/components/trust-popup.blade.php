@php
    $shopeeUrl = 'https://shopee.co.id/recordshoesofficial';
    $tiktokUrl = 'https://www.tiktok.com/@recordshoesofficial_id';

    $rawPopupIds = \Illuminate\Support\Facades\DB::table('website_settings')
        ->where('key', 'trust_popup_product_ids')
        ->value('value');
    $popupIds = array_values(array_filter(array_map('intval', json_decode($rawPopupIds ?: '[]', true) ?: [])));

    $popupProducts = count($popupIds)
        ? \App\Models\Product::query()
            ->whereIn('id', $popupIds)
            ->where('status', 'active')
            ->with(['activeDiscount', 'variants.activeDiscount'])
            ->take(4)
            ->get()
        : collect();
@endphp

<div x-data="{
        open: false,
        skipOnceKey: 'record_trust_popup_skip_once',
        init() {
            let skipOnce = false;
            try {
                if (sessionStorage.getItem(this.skipOnceKey)) {
                    skipOnce = true;
                    sessionStorage.removeItem(this.skipOnceKey);
                }
            } catch (e) {}

            if (!skipOnce) {
                this.open = true;
            }
        },
        skipNextLoad() {
            try { sessionStorage.setItem(this.skipOnceKey, '1'); } catch (e) {}
        },
        trackClick(action, productName = '') {
            try {
                fetch('/track/trust-popup', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ action, product_name: productName }),
                    keepalive: true
                }).catch(() => {});
            } catch (e) {}
        },
        closeModal() {
            this.open = false;
        }
    }"
    @keydown.escape.window="if (open) closeModal()">

    {{-- Floating Trust Pill (Samping Kanan, di atas tombol stopwatch) --}}
    <button type="button"
        x-cloak
        x-show="!open"
        @click="open = true"
        aria-label="Info Jaminan Resmi & Harga Termurah"
        class="fixed right-3 bottom-24 sm:right-6 sm:bottom-24 z-40 inline-flex items-center gap-2 rounded-full bg-[#1B3A6B] hover:bg-[#142c52] text-white px-3.5 py-2 shadow-lg border border-white/15 text-xs font-semibold transition-transform hover:scale-[1.03] active:scale-95">
        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-500 text-white text-[10px]">
            <i class="fas fa-shield-alt"></i>
        </span>
        <span class="leading-tight text-left">
            <span class="block text-[10px] text-blue-200 font-medium">100% Original</span>
            <span>Ada di Ramayana</span>
        </span>
    </button>

    {{-- Pop-up Modal Trust & Harga Termurah --}}
    <div x-cloak
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-[2px]"
        @click.self="closeModal()">

        <div x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="relative w-full max-w-2xl max-h-[94vh] overflow-y-auto rounded-2xl bg-white shadow-2xl border border-slate-100">

            {{-- Header super ringkas --}}
            <div class="bg-gradient-to-r from-[#1B3A6B] to-[#264d8c] px-4 py-2.5 text-white">
                <button type="button"
                    @click="closeModal()"
                    aria-label="Tutup pop-up"
                    class="absolute top-2.5 right-2.5 w-7 h-7 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition">
                    <i class="fas fa-times text-xs"></i>
                </button>

                <div class="pr-8 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 border border-emerald-300/30 px-2 py-0.5 text-[10px] font-bold tracking-wide text-emerald-200">
                        <i class="fas fa-check-circle"></i> 100% BARANG ORIGINAL
                    </span>
                    <span class="text-[11px] text-blue-100 font-medium">Ada di Ramayana Dept. Store se-Indonesia</span>
                </div>
                <h3 class="mt-1 text-sm sm:text-base font-extrabold leading-tight pr-7">
                    Harga Termurah Hanya di Website Resmi
                </h3>
            </div>

            {{-- Body padat agar muat 1 layar tanpa scroll --}}
            <div class="p-3 sm:p-4 space-y-2.5">
                {{-- Info singkat (1 baris compact) --}}
                <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                    <span class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-[#1B3A6B] border border-blue-100 px-2 py-0.5">
                        <i class="fas fa-store text-[9px]"></i> Gerai Ramayana se-Indonesia
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 px-2 py-0.5">
                        <i class="fas fa-tags text-[9px]"></i> 0% Biaya Admin Web
                    </span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100 px-2 py-0.5">
                        <i class="fas fa-shield-alt text-[9px]"></i> Garansi Paket Aman &amp; Resi Resmi
                    </span>
                </div>

                {{-- Produk Pilihan (gaya kartu beranda yang ringkas) --}}
                @if($popupProducts->isNotEmpty())
                    <div class="grid {{ $popupProducts->count() >= 3 ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-2' }} gap-2">
                        @foreach($popupProducts as $p)
                            @php
                                $vFirst = $p->variants->firstWhere('stock', '>', 0) ?? $p->variants->first();
                                $oriPrice = (float) ($vFirst?->final_price ?? $p->base_price ?? 0);
                                $finalPrice = (float) ($vFirst?->effective_price ?? $p->effective_price ?? $oriPrice);
                                $hemat = max(0, $oriPrice - $finalPrice);
                                $discPct = (int) round((float) ($vFirst?->effective_discount_pct ?? $p->discount_percentage ?? 0));
                                $hasDisc = $hemat > 0 && $finalPrice < $oriPrice;
                            @endphp
                            <a href="{{ route('products.show', $p->slug) }}"
                                @click="trackClick('product', @js($p->name)); skipNextLoad()"
                                class="flex flex-col rounded-xl border border-gray-100 hover:border-[#1B3A6B] bg-white overflow-hidden shadow-xs hover:shadow-md transition group">
                                <div class="relative h-24 sm:h-28 w-full bg-slate-100 overflow-hidden">
                                    <img src="{{ $p->image_url }}" alt="{{ $p->name }}"
                                        class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                    @if($discPct > 0)
                                        <span class="absolute top-1.5 left-1.5 rounded bg-rose-600 text-white px-1.5 py-0.5 text-[9px] font-extrabold">
                                            -{{ $discPct }}%
                                        </span>
                                    @endif
                                </div>
                                <div class="p-2 flex-1 flex flex-col justify-between gap-1">
                                    <p class="text-[11px] font-bold text-slate-800 group-hover:text-[#1B3A6B] line-clamp-1">
                                        {{ $p->name }}
                                    </p>
                                    <div>
                                        <div class="flex items-baseline gap-1 flex-wrap">
                                            <span class="text-xs font-black text-rose-600">
                                                Rp {{ number_format($finalPrice, 0, ',', '.') }}
                                            </span>
                                            @if($hasDisc)
                                                <span class="text-[10px] text-slate-400 line-through">
                                                    Rp {{ number_format($oriPrice, 0, ',', '.') }}
                                                </span>
                                            @endif
                                        </div>
                                        @if($hasDisc)
                                            <span class="mt-0.5 inline-block rounded-full bg-rose-50 border border-rose-200 text-rose-700 px-1.5 py-0.2 text-[9px] font-bold">
                                                Hemat Rp {{ number_format($hemat, 0, ',', '.') }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif

                {{-- CTA Utama + Jaring Pengaman Marketplace ringkas --}}
                <button type="button"
                    @click="trackClick('continue_web'); closeModal()"
                    class="w-full rounded-xl bg-[#1B3A6B] hover:bg-[#142c52] text-white font-bold text-xs sm:text-sm py-2.5 px-4 shadow-sm transition">
                    Lanjut Belanja di Website (Harga Termurah)
                </button>

                <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
                    <p class="text-[10px] text-slate-500">
                        Masih ragu? Cek toko resmi kami <span class="text-slate-400">(harga ikut admin platform)</span>:
                    </p>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ $shopeeUrl }}" target="_blank" rel="noopener noreferrer"
                            @click="trackClick('shopee')"
                            class="inline-flex items-center gap-1 rounded-lg border border-orange-200 bg-orange-50 hover:bg-orange-100 text-orange-700 px-2.5 py-1 text-[11px] font-bold transition">
                            <i class="fas fa-shopping-bag"></i> Shopee
                        </a>
                        <a href="{{ $tiktokUrl }}" target="_blank" rel="noopener noreferrer"
                            @click="trackClick('tiktok')"
                            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-100 hover:bg-slate-200 text-slate-800 px-2.5 py-1 text-[11px] font-bold transition">
                            <i class="fab fa-tiktok"></i> TikTok Shop
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
