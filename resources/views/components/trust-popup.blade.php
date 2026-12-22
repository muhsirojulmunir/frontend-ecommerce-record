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
            ->with(['category', 'activeDiscount', 'images', 'variants.activeDiscount'])
            ->inRandomOrder()
            ->take(2)
            ->get()
        : collect();

    $popupCount = $popupProducts->count();
    $modalWidthClass = match ($popupCount) {
        0, 1 => 'max-w-sm',
        2 => 'max-w-2xl',
        3 => 'max-w-4xl',
        default => 'max-w-5xl',
    };
    $gridColsClass = match ($popupCount) {
        1 => 'flex justify-center',
        2 => 'flex gap-3 overflow-x-auto snap-x pb-1 sm:grid sm:grid-cols-2 sm:overflow-visible',
        3 => 'flex gap-3 overflow-x-auto snap-x pb-1 sm:grid sm:grid-cols-3 sm:overflow-visible',
        default => 'flex gap-3 overflow-x-auto snap-x pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible',
    };
@endphp

<div x-data="{
        open: false,
        visitedKey: 'record_trust_popup_visited_v1',
        init() {
            let navType = 'navigate';
            try {
                const nav = performance.getEntriesByType && performance.getEntriesByType('navigation');
                if (nav && nav[0] && nav[0].type) {
                    navType = nav[0].type;
                }
            } catch (e) {}

            let firstOpen = true;
            try {
                firstOpen = !sessionStorage.getItem(this.visitedKey);
                sessionStorage.setItem(this.visitedKey, '1');
            } catch (e) {}

            if (firstOpen || navType === 'reload') {
                this.open = true;
            }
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
    }" @keydown.escape.window="if (open) closeModal()">

    {{-- Floating Trust Pill (Samping Kanan, di atas tombol stopwatch) --}}
    <button type="button" x-cloak x-show="!open" @click="open = true" aria-label="Info Jaminan Resmi & Harga Termurah"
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
    <div x-cloak x-show="open" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-[2px]"
        @click.self="closeModal()">

        <div x-show="open" x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-95 translate-y-2"
            class="relative w-full {{ $modalWidthClass }} max-h-[95vh] overflow-y-auto rounded-2xl bg-white shadow-2xl border border-slate-100">

            {{-- Header super ringkas --}}
            <div class="bg-gradient-to-r from-[#1B3A6B] to-[#264d8c] px-4 py-2.5 text-white">
                <button type="button" @click="closeModal()" aria-label="Tutup pop-up"
                    class="absolute top-2.5 right-2.5 w-7 h-7 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition">
                    <i class="fas fa-times text-xs"></i>
                </button>

                <div class="pr-8 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 border border-emerald-300/30 px-2 py-0.5 text-[10px] font-bold tracking-wide text-emerald-200">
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
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-[#1B3A6B] border border-blue-100 px-2 py-0.5">
                        <i class="fas fa-store text-[9px]"></i> Gerai Ramayana se-Indonesia
                    </span>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-[#1B3A6B] border border-blue-100 px-2 py-0.5">
                        <i class="fas fa-tags text-[9px]"></i> Lebih Murah dari Shopee &amp; TikTok
                    </span>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-[#1B3A6B] border border-blue-100 px-2 py-0.5">
                        <i class="fas fa-shield-alt text-[9px]"></i> Garansi Paket Aman
                    </span>
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-blue-50 text-[#1B3A6B] border border-blue-100 px-2 py-0.5">
                        <i class="fas fa-truck text-[9px]"></i> Gratis Ongkir
                    </span>
                </div>

                {{-- Produk Pilihan: memakai komponen kartu beranda (<x-product-card />) agar sama persis --}}
                @if($popupProducts->isNotEmpty())
                    <div class="{{ $gridColsClass }}">
                        @foreach($popupProducts as $p)
                            <div class="{{ $popupCount === 1 ? 'w-full' : 'w-[220px] shrink-0 snap-start sm:w-auto sm:shrink' }}"
                                @click="if ($event.target.closest('a')) { trackClick('product', @js($p->name)); }">
                                <x-product-card :product="$p" />
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Label Promosi (bukan tombol / tidak bisa diklik) --}}
                <div
                    class="w-full rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold text-xs sm:text-sm py-2.5 px-4 flex items-center justify-center gap-2 select-none pointer-events-none">
                    <i class="fas fa-truck text-emerald-600"></i>
                    <span>Gratis Pengiriman Seluruh Indonesia</span>
                </div>

                <div
                    class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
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