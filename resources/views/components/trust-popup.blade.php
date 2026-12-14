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
        storageKey: 'record_trust_popup_seen_v1',
        timer: null,
        init() {
            try {
                if (localStorage.getItem(this.storageKey)) return;
            } catch (e) {}

            const showOnce = () => {
                if (this.open) return;
                this.open = true;
                this.markSeen();
                window.removeEventListener('scroll', onScroll);
                if (this.timer) clearTimeout(this.timer);
            };

            const onScroll = () => {
                const docH = document.documentElement.scrollHeight - window.innerHeight;
                if (docH > 0 && (window.scrollY / docH) >= 0.35) {
                    showOnce();
                }
            };

            this.timer = setTimeout(showOnce, 6000);
            window.addEventListener('scroll', onScroll, { passive: true });
        },
        markSeen() {
            try { localStorage.setItem(this.storageKey, '1'); } catch (e) {}
        },
        closeModal() {
            this.open = false;
            this.markSeen();
        }
    }"
    @keydown.escape.window="if (open) closeModal()">

    {{-- Floating Trust Pill (Pojok Kiri Bawah, di bawah z-index toast pembelian) --}}
    <button type="button"
        @click="open = true"
        aria-label="Info Jaminan Resmi & Harga Termurah"
        class="fixed bottom-4 left-3 sm:left-6 sm:bottom-6 z-40 inline-flex items-center gap-2 rounded-full bg-[#1B3A6B] hover:bg-[#142c52] text-white px-3.5 py-2 shadow-lg border border-white/15 text-xs font-semibold transition-transform hover:scale-[1.03] active:scale-95">
        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-500 text-white text-[10px]">
            <i class="fas fa-shield-alt"></i>
        </span>
        <span class="leading-tight text-left">
            <span class="block text-[10px] text-blue-200 font-medium">Official Brand</span>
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
            class="relative w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl bg-white shadow-2xl border border-slate-100">

            {{-- Header --}}
            <div class="bg-gradient-to-r from-[#1B3A6B] to-[#264d8c] px-5 pt-5 pb-4 text-white">
                <button type="button"
                    @click="closeModal()"
                    aria-label="Tutup pop-up"
                    class="absolute top-3.5 right-3.5 w-8 h-8 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition">
                    <i class="fas fa-times text-sm"></i>
                </button>

                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/20 border border-emerald-300/30 px-2.5 py-0.5 text-[11px] font-bold tracking-wide text-emerald-200">
                    <i class="fas fa-check-circle"></i> OFFICIAL BRAND TERPERCAYA
                </span>
                <h3 class="mt-2 text-lg font-extrabold leading-snug">
                    Hadir di Ramayana Dept. Store Seluruh Indonesia
                </h3>
                <p class="mt-1 text-xs text-blue-100 leading-relaxed">
                    Belanja langsung dari website resmi Record Shoes — dijamin 100% original dengan harga paling hemat.
                </p>
            </div>

            {{-- Body --}}
            <div class="p-5 space-y-3">
                <div class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 border border-slate-100">
                    <div class="w-8 h-8 rounded-lg bg-blue-100 text-[#1B3A6B] flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-store text-sm"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-900">Tersedia di Gerai Offline Ramayana</p>
                        <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
                            Produk kami bukan toko fiktif — tersedia resmi di gerai Ramayana Dept. Store seluruh Indonesia.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-3 rounded-xl bg-emerald-50/70 p-3 border border-emerald-100">
                    <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-tags text-sm"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-900">Harga Termurah Hanya di Website Ini</p>
                        <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
                            Lebih murah dibanding marketplace karena <span class="font-semibold text-emerald-700">tanpa potongan biaya admin platform</span>.
                        </p>
                    </div>
                </div>

                <div class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 border border-slate-100">
                    <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center flex-shrink-0">
                        <i class="fas fa-shield-alt text-sm"></i>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-900">Pembayaran Resmi &amp; Resi Otomatis</p>
                        <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
                            Virtual Account Bank (BNI, BRI, BSI, Mandiri), QRIS, serta lacak paket real-time JNE, J&amp;T, dan SiCepat.
                        </p>
                    </div>
                </div>

                {{-- Produk Pilihan Harga Web (diatur dari Kelola Produk admin) --}}
                @if($popupProducts->isNotEmpty())
                    <div class="pt-1">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">
                            Pilihan Produk Harga Termurah Web
                        </p>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($popupProducts as $p)
                                @php
                                    $vFirst = $p->variants->firstWhere('stock', '>', 0) ?? $p->variants->first();
                                    $oriPrice = (float) ($vFirst?->price ?? $p->base_price ?? 0);
                                    $finalPrice = (float) ($vFirst?->final_price ?? $p->final_price ?? $oriPrice);
                                    $hasDisc = $finalPrice > 0 && $finalPrice < $oriPrice;
                                @endphp
                                <a href="{{ route('products.show', $p->slug) }}"
                                    @click="markSeen()"
                                    class="flex items-center gap-2 rounded-xl border border-slate-200 hover:border-[#1B3A6B] bg-white p-2 transition group">
                                    <img src="{{ $p->image_url }}" alt="{{ $p->name }}"
                                        class="w-11 h-11 rounded-lg object-cover bg-slate-100 flex-shrink-0">
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[11px] font-bold text-slate-800 group-hover:text-[#1B3A6B] line-clamp-1">
                                            {{ $p->name }}
                                        </p>
                                        @if($hasDisc)
                                            <p class="text-[10px] text-slate-400 line-through leading-tight">
                                                Rp {{ number_format($oriPrice, 0, ',', '.') }}
                                            </p>
                                        @endif
                                        <p class="text-xs font-extrabold text-rose-600 leading-tight">
                                            Rp {{ number_format($finalPrice, 0, ',', '.') }}
                                        </p>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- CTA Utama --}}
                <button type="button"
                    @click="closeModal()"
                    class="w-full mt-1 rounded-xl bg-[#1B3A6B] hover:bg-[#142c52] text-white font-bold text-sm py-3 px-4 shadow-md transition">
                    Lanjut Belanja di Website (Harga Termurah)
                </button>

                {{-- Jaring Pengaman Marketplace --}}
                <div class="pt-3 border-t border-slate-100 text-center">
                    <p class="text-[11px] text-slate-500 leading-relaxed">
                        Masih ragu transaksi di website? Cek toko &amp; ulasan resmi kami di marketplace
                        <span class="text-slate-400">(harga menyesuaikan admin platform)</span>:
                    </p>
                    <div class="mt-2.5 flex items-center justify-center gap-2.5">
                        <a href="{{ $shopeeUrl }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-orange-200 bg-orange-50 hover:bg-orange-100 text-orange-700 px-3.5 py-1.5 text-xs font-bold transition">
                            <i class="fas fa-shopping-bag"></i> Shopee Official
                        </a>
                        <a href="{{ $tiktokUrl }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-100 hover:bg-slate-200 text-slate-800 px-3.5 py-1.5 text-xs font-bold transition">
                            <i class="fab fa-tiktok"></i> TikTok Shop
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
