@props(['product'])

@php
    $discountEndsAt = $product->activeDiscount?->ends_at;
    $discountEndsAtTimestamp = $discountEndsAt ? $discountEndsAt->timestamp : null;

    // Peta warna kata tunggal (untuk warna tunggal maupun kombinasi dua warna seperti "Hitam Putih")
    $tokenToHex = static function (string $token): ?string {
        $t = strtolower(trim($token));
        return match (true) {
            str_contains($t, 'hitam') || str_contains($t, 'black')     => '#1e293b',
            str_contains($t, 'putih') || str_contains($t, 'white')     => '#f8fafc',
            str_contains($t, 'maroon') || str_contains($t, 'burgundy') => '#7f1d1d',
            str_contains($t, 'merah') || str_contains($t, 'red')       => '#dc2626',
            str_contains($t, 'navy')                                   => '#1e3a8a',
            str_contains($t, 'biru') || str_contains($t, 'blue')       => '#2563eb',
            str_contains($t, 'abu') || str_contains($t, 'grey') || str_contains($t, 'gray') => '#64748b',
            str_contains($t, 'coklat') || str_contains($t, 'brown')    => '#78350f',
            str_contains($t, 'hijau') || str_contains($t, 'green')     => '#15803d',
            str_contains($t, 'pink')                                   => '#ec4899',
            str_contains($t, 'kuning') || str_contains($t, 'yellow')   => '#eab308',
            str_contains($t, 'cream') || str_contains($t, 'beige') || str_contains($t, 'khaki') || str_contains($t, 'mocca') => '#e7dcc8',
            str_contains($t, 'ungu') || str_contains($t, 'purple')     => '#7e22ce',
            str_contains($t, 'orange') || str_contains($t, 'oranye')   => '#ea580c',
            default                                                    => null,
        };
    };

    $swatchBackground = static function (?string $name, ?string $dbHex) use ($tokenToHex): string {
        $lower = strtolower(trim((string) $name));
        if (str_contains($lower, 'mystery')) {
            return 'linear-gradient(135deg, #f59e0b 0%, #b45309 100%)';
        }

        $dbHexes = array_values(array_filter(
            array_map('trim', explode(',', (string) $dbHex)),
            static fn ($h) => (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $h)
        ));
        if (count($dbHexes) === 2) {
            return "linear-gradient(135deg, {$dbHexes[0]} 50%, {$dbHexes[1]} 50%)";
        }
        if (count($dbHexes) >= 3) {
            return "linear-gradient(135deg, {$dbHexes[0]} 0% 33.33%, {$dbHexes[1]} 33.33% 66.66%, {$dbHexes[2]} 66.66% 100%)";
        }

        $parts = preg_split('/[\s\/,&+\-]+/', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $hexes = [];
        foreach ($parts as $p) {
            if ($h = $tokenToHex($p)) {
                $hexes[] = $h;
            }
        }
        $hexes = array_values(array_unique($hexes));

        if (count($hexes) >= 2) {
            return "linear-gradient(135deg, {$hexes[0]} 50%, {$hexes[1]} 50%)";
        }
        if (count($dbHexes) === 1 && strtoupper($dbHexes[0]) !== '#CCCCCC') {
            return $dbHexes[0];
        }
        return $hexes[0] ?? ($dbHexes[0] ?? '#cbd5e1');
    };

    $coverUrl = $product->image_url;

    // Peta foto pertama tiap warna (dari relasi images yang sudah eager-loaded)
    $colorImageMap = [];
    if ($product->relationLoaded('images')) {
        foreach ($product->images->whereNotNull('color') as $img) {
            if (! isset($colorImageMap[$img->color]) && filled($img->image_url)) {
                $colorImageMap[$img->color] = $img->image_url;
            }
        }
    }

    // Daftar warna unik dan daftar ukuran unik dari variants
    $variants = $product->relationLoaded('variants') ? $product->variants : collect();
    $colorList = $variants
        ->filter(fn ($v) => filled($v->color))
        ->unique('color')
        ->map(fn ($v) => [
            'name' => $v->color,
            'bg'   => $swatchBackground($v->color, $v->color_hex),
            'img'  => $colorImageMap[$v->color] ?? $coverUrl,
        ])
        ->values()
        ->all();

    $sizeList = $variants
        ->filter(fn ($v) => filled($v->size))
        ->pluck('size')
        ->unique()
        ->sort(SORT_NATURAL)
        ->values()
        ->all();

    $variantsPayload = $variants->map(fn ($v) => [
        'id'             => $v->id,
        'color'          => (string) $v->color,
        'size'           => (string) $v->size,
        'stock'          => (int) $v->stock,
        'basePrice'      => (float) $v->final_price,
        'effectivePrice' => (float) $v->effective_price,
        'discountPct'    => (int) round((float) $v->effective_discount_pct),
    ])->values()->all();

    // Pilihan awal: varian pertama yang masih punya stok
    $firstAvailable   = $variants->first(fn ($v) => (int) $v->stock > 0) ?? $variants->first();
    $initialColor     = $firstAvailable?->color ?? ($colorList[0]['name'] ?? '');
    $initialSize      = $firstAvailable?->size ?? ($sizeList[0] ?? '');
    $initialVariantId = $firstAvailable?->id ?? '';
    $initialImg       = $colorImageMap[$initialColor] ?? $coverUrl;
@endphp

<div class="bg-white border border-gray-200/90 rounded-2xl shadow-xs hover:shadow-lg transition-all duration-300 flex flex-col group relative p-3 sm:p-3.5"
     x-data="{
        imgLoaded: false,
        activeImage: @js($initialImg),
        coverImage: @js($coverUrl),
        colors: @js($colorList),
        sizes: @js($sizeList),
        variants: @js($variantsPayload),
        selectedColor: @js($initialColor),
        selectedSize: @js($initialSize),
        selectedVariantId: @js($initialVariantId),
        addingToCart: false,
        addedToCart: false,
        price: {{ (float) ($firstAvailable?->effective_price ?? $product->effective_price) }},
        basePrice: {{ (float) ($firstAvailable?->final_price ?? $product->base_price) }},
        discountPct: {{ (int) round((float) ($firstAvailable?->effective_discount_pct ?? $product->discount_percentage)) }},

        init() {
            if (this.$refs.cardImg && this.$refs.cardImg.complete) {
                this.imgLoaded = true;
            }
        },

        selectColor(colorObj) {
            this.selectedColor = colorObj.name;
            const nextImg = colorObj.img || this.coverImage;
            if (nextImg && nextImg !== this.activeImage) {
                this.imgLoaded = false;
                this.activeImage = nextImg;
            }
            const matchSameSize = this.variants.find(v => v.color === colorObj.name && v.size === this.selectedSize && v.stock > 0);
            const matchAnyStock = this.variants.find(v => v.color === colorObj.name && v.stock > 0);
            const fallback = this.variants.find(v => v.color === colorObj.name);
            const chosen = matchSameSize || matchAnyStock || fallback;
            if (chosen) {
                this.selectedSize = chosen.size;
                this.applyVariant(chosen);
            }
        },

        selectSize(sz) {
            const match = this.variants.find(v => (this.selectedColor ? v.color === this.selectedColor : true) && v.size === sz);
            if (!match || match.stock <= 0) return;
            this.selectedSize = sz;
            this.applyVariant(match);
        },

        sizeStock(sz) {
            const match = this.variants.find(v => (this.selectedColor ? v.color === this.selectedColor : true) && v.size === sz);
            return match ? match.stock : 0;
        },

        applyVariant(v) {
            this.selectedVariantId = v.id;
            this.price = v.effectivePrice;
            this.basePrice = v.basePrice;
            this.discountPct = v.discountPct;
            this.addedToCart = false;
        },

        async quickAddToCart() {
            if (this.addingToCart || ! {{ $product->isInStock() ? 'true' : 'false' }}) return;
            this.addingToCart = true;
            try {
                const fd = new FormData();
                fd.append('_token', document.querySelector('meta[name=csrf-token]')?.content || @js(csrf_token()));
                fd.append('product_id', '{{ $product->id }}');
                fd.append('quantity', '1');
                if (this.selectedVariantId) {
                    fd.append('product_variant_id', this.selectedVariantId);
                }
                const res = await fetch(@js(route('cart.store')), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await res.json();
                this.addedToCart = true;
                if (this.$refs.cardImg && window.flyToCart) {
                    window.flyToCart(this.$refs.cardImg);
                }
                window.dispatchEvent(new CustomEvent('cart-count-updated', { detail: { count: data.cart_count } }));
            } catch (e) {
                console.error('Quick add failed:', e);
            } finally {
                this.addingToCart = false;
            }
        },

        get hematAmount() {
            return Math.max(0, Math.round(this.basePrice - this.price));
        },

        formatRp(n) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.max(0, Math.round(n)));
        },

        formatHemat(n) {
            if (n >= 1000000) {
                const jt = (n / 1000000).toFixed(1).replace(/\.0$/, '').replace('.', ',');
                return 'Hemat Rp ' + jt + ' jt';
            }
            if (n >= 10000) {
                return 'Hemat Rp ' + Math.round(n / 1000) + 'rb';
            }
            return 'Hemat ' + this.formatRp(n);
        },

        get detailUrl() {
            const base = @js(route('products.show', $product->slug));
            const params = new URLSearchParams();
            if (this.selectedColor) params.set('color', this.selectedColor);
            if (this.selectedSize) params.set('size', this.selectedSize);
            const qs = params.toString();
            return qs ? (base + '?' + qs) : base;
        }
     }">

    <!-- Badge Status (SOLD / DISKON) & Countdown di Pojok Kiri Atas -->
    <div class="kartu-badge-wrap">
        @if(!$product->isInStock())
            <span class="bg-warning text-white text-[9px] sm:text-[10px] font-bold px-2 py-0.5 uppercase tracking-wider rounded-md shadow-xs">
                SOLD
            </span>
        @elseif($product->hasDiscount())
            <span class="bg-accent text-white text-[9px] sm:text-[10px] font-bold px-2 py-0.5 uppercase tracking-wider rounded-md shadow-xs"
                  x-show="discountPct > 0"
                  x-text="'DISKON ' + discountPct + '%'">
                DISKON {{ $product->discount_percentage }}%
            </span>
            @if($discountEndsAtTimestamp)
                <span
                    x-data="discountCountdown({{ $discountEndsAtTimestamp }})"
                    x-init="init()"
                    x-show="!expired"
                    x-cloak
                    class="kartu-countdown-badge"
                    title="Diskon berakhir {{ $discountEndsAt->translatedFormat('d M Y') }}"
                >
                    <svg class="kartu-countdown-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="kartu-countdown-label">Diskon <span class="kartu-countdown-label-desktop">berakhir:</span></span>
                    <span class="kartu-countdown-time" x-text="display"></span>
                </span>
            @endif
        @endif
    </div>

    <!-- Quick Add to Cart icon di Pojok Kanan Atas -->
    <div class="kartu-cart-wrap">
        <button type="button"
            @click.prevent="quickAddToCart()"
            :disabled="addingToCart || {{ $product->isInStock() ? 'false' : 'true' }}"
            class="kartu-cart-btn cursor-pointer"
            :class="addedToCart ? 'bg-slate-500 border-slate-500 text-white' : 'bg-white/95 text-gray-600 hover:text-primary hover:scale-110 border-gray-200'"
            title="Masukkan Keranjang">
            <svg x-show="!addedToCart" :class="addingToCart ? 'animate-pulse' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            <svg x-show="addedToCart" x-cloak x-transition.scale.duration.300ms fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
            </svg>
        </button>
    </div>

    <!-- Product Image with Loading Skeleton & Hover Add-to-Cart Button -->
    <div class="overflow-hidden mb-3 aspect-square bg-[#f7f6f3] rounded-xl relative group/img">
        <div x-show="!imgLoaded" class="kartu-skeleton absolute inset-0 z-10 rounded-xl" aria-hidden="true"></div>
        <a :href="detailUrl" class="block w-full h-full">
            <img x-ref="cardImg"
                :src="activeImage"
                x-on:load="imgLoaded = true"
                x-on:error="imgLoaded = true; activeImage = 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?w=400&q=80'"
                alt="{{ $product->name }}"
                class="object-cover w-full h-full group-hover:scale-105 transition-all duration-300"
                :class="imgLoaded ? 'opacity-100' : 'opacity-0'"
                loading="lazy">
        </a>
        @if($product->isInStock())
            <div class="absolute inset-x-2.5 bottom-2.5 z-20 opacity-0 translate-y-1 group-hover/img:opacity-100 group-hover/img:translate-y-0 transition-all duration-200 pointer-events-none group-hover/img:pointer-events-auto">
                <button type="button"
                    @click.prevent.stop="quickAddToCart()"
                    :disabled="addingToCart"
                    class="w-full py-2 px-3 rounded-lg text-[10px] sm:text-[11px] font-bold shadow-md transition flex items-center justify-center gap-1.5 cursor-pointer"
                    :class="addedToCart
                        ? 'bg-slate-500 hover:bg-slate-600 text-white'
                        : 'bg-emerald-600 hover:bg-emerald-700 text-white'">
                    <i class="fa-solid" :class="addedToCart ? 'fa-check' : (addingToCart ? 'fa-spinner fa-spin' : 'fa-cart-plus')"></i>
                    <span x-text="addedToCart ? 'Sudah di Keranjang' : (addingToCart ? 'Menambahkan...' : 'Tambahkan ke Keranjang')"></span>
                </button>
            </div>
        @endif
    </div>

    <!-- Product Info (rapat & rapi tanpa celah kosong di tengah) -->
    <div class="flex-grow flex flex-col text-left">
        <div class="space-y-1.5">
            <p class="text-[9px] sm:text-[10px] uppercase font-bold tracking-wider text-slate-400">
                {{ $product->category->name }}
            </p>

            <a :href="detailUrl" class="block">
                <h4 class="text-xs sm:text-[13px] font-bold text-slate-900 hover:text-primary line-clamp-2 min-h-[34px] leading-snug">
                    {{ $product->name }}
                </h4>
            </a>

            @if(($product->jumlah_ulasan ?? 0) > 0)
                <a :href="detailUrl + '#ulasan'" class="inline-flex items-center gap-1 text-[10px] sm:text-[11px] text-slate-600 hover:text-primary">
                    <span class="inline-flex items-center gap-0.5 text-amber-400">
                        @for($b = 1; $b <= 5; $b++)
                            <i class="fa-solid fa-star {{ $b <= round($product->bintang_rata) ? 'text-amber-400' : 'text-gray-200' }} text-[9px] sm:text-[10px]"></i>
                        @endfor
                    </span>
                    <span class="font-bold text-slate-800">{{ number_format((float) $product->bintang_rata, 1, ',', '.') }}</span>
                    <span class="text-slate-400">({{ $product->jumlah_ulasan }} ulasan)</span>
                </a>
            @endif

            <!-- Price + Strikethrough + Hemat Pill (1 baris) -->
            <div class="flex items-center gap-1 sm:gap-1.5 flex-nowrap overflow-hidden pt-0.5">
                <span class="text-[13px] sm:text-[15px] font-black whitespace-nowrap shrink-0"
                      :class="discountPct > 0 ? 'text-rose-800' : 'text-slate-900'"
                      x-text="formatRp(price)">
                    {{ $product->formatted_price }}
                </span>

                <template x-if="hematAmount > 0">
                    <span class="text-[9.5px] sm:text-[10.5px] text-slate-400 line-through whitespace-nowrap truncate min-w-0" x-text="formatRp(basePrice)"></span>
                </template>

                <template x-if="hematAmount > 0">
                    <span class="inline-block bg-rose-50 text-rose-700 border border-rose-200/70 text-[8.5px] sm:text-[9.5px] font-bold px-1.5 py-0.5 rounded-full whitespace-nowrap shrink-0"
                          x-text="formatHemat(hematAmount)"></span>
                </template>
            </div>

            <!-- Dual-Tone Color Swatches (1 baris bersama nama warna) -->
            @if(! empty($colorList))
                <div class="flex items-center gap-1.5 flex-nowrap min-w-0 pt-1">
                    <div class="flex items-center gap-1.5 shrink-0">
                        <template x-for="c in colors" :key="c.name">
                            <button type="button"
                                @click="selectColor(c)"
                                :title="c.name"
                                :aria-label="'Pilih warna ' + c.name"
                                class="w-4 h-4 sm:w-[18px] sm:h-[18px] rounded-full border border-black/20 transition-all cursor-pointer shrink-0"
                                :class="selectedColor === c.name ? 'ring-2 ring-offset-1 ring-slate-900 scale-105' : 'hover:scale-105 opacity-85 hover:opacity-100'"
                                :style="'background:' + c.bg">
                            </button>
                        </template>
                    </div>
                    <span class="text-[10px] sm:text-[11px] font-medium text-slate-500 truncate min-w-0" x-text="selectedColor"></span>
                </div>
            @endif

            <!-- Size Pills -->
            @if(! empty($sizeList))
                <div class="flex flex-wrap gap-1 pt-0.5">
                    @foreach(array_slice($sizeList, 0, 5) as $sz)
                        <button type="button"
                            @click="selectSize(@js((string) $sz))"
                            :disabled="sizeStock(@js((string) $sz)) <= 0"
                            class="px-1.5 sm:px-2 py-0.5 rounded-lg border text-[10px] font-bold transition cursor-pointer disabled:opacity-40 disabled:line-through disabled:cursor-not-allowed"
                            :class="selectedSize === @js((string) $sz)
                                ? 'border-slate-900 bg-slate-900/5 text-slate-900 ring-1 ring-slate-900/20'
                                : 'border-gray-200 bg-white text-slate-600 hover:border-gray-400'">
                            {{ $sz }}
                        </button>
                    @endforeach
                    @if(count($sizeList) > 5)
                        <a :href="detailUrl" class="px-1.5 sm:px-2 py-0.5 rounded-lg border border-dashed border-gray-300 text-[10px] font-semibold text-slate-500 hover:text-primary">
                            +{{ count($sizeList) - 5 }}
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <!-- Bottom Action Block (sejajar rapi di bawah semua kartu) -->
        <div class="mt-auto pt-3 space-y-2">
            @if(isset($campaignVoucher) && $campaignVoucher && $campaignVoucher->appliesToProduct($product))
                @php
                    $labelKlaim = $campaignVoucher->isFreeShipping()
                        ? 'Gratis Ongkir s/d Rp ' . ($campaignVoucher->amount >= 1000 ? number_format($campaignVoucher->amount / 1000, 0, ',', '.') . 'rb' : number_format($campaignVoucher->amount, 0, ',', '.'))
                        : 'Voucher ' . $campaignVoucher->formatted_amount;
                @endphp
                <div>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 border border-emerald-200 text-emerald-700 text-[9px] sm:text-[10px] font-bold tracking-tight">
                        <i class="fa-solid fa-truck-fast text-[9px]"></i>
                        <span>{{ $labelKlaim }}</span>
                    </span>
                </div>
            @endif

            @if(!$product->isInStock())
                <button disabled class="w-full bg-gray-200 text-gray-400 text-[11px] sm:text-xs font-bold py-2 sm:py-2.5 rounded-xl uppercase tracking-wide cursor-not-allowed">
                    STOK HABIS
                </button>
            @else
                <a :href="detailUrl"
                    class="block w-full bg-accent hover:bg-accent-light text-white text-[11px] sm:text-xs font-bold py-2 sm:py-2.5 rounded-xl transition uppercase tracking-wide text-center shadow-2xs">
                    BELI SEKARANG
                </a>
            @endif
        </div>
    </div>
</div>

@once
<style>
    @keyframes kartu-skeleton-wave {
        0%   { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }
    .kartu-skeleton {
        background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%);
        background-size: 200% 100%;
        animation: kartu-skeleton-wave 1.4s ease-in-out infinite;
    }

    .kartu-badge-wrap {
        position: absolute;
        top: 10px;
        left: 10px;
        z-index: 20;
        display: flex;
        flex-direction: column;
        gap: 3px;
        align-items: flex-start;
    }

    .kartu-countdown-badge {
        display: inline-flex;
        align-items: center;
        gap: 3px;
        background: #dc2626;
        color: #ffffff;
        font-size: 8px;
        font-weight: 800;
        padding: 2px 5.5px;
        border-radius: 4px;
        box-shadow: 0 1px 3px rgba(220, 38, 38, 0.35);
        line-height: 1.1;
    }
    .kartu-countdown-icon {
        width: 10px;
        height: 10px;
        flex-shrink: 0;
        color: #fef08a;
        animation: kartu-detak 1.5s ease-in-out infinite;
    }
    .kartu-countdown-label {
        font-weight: 700;
        text-transform: uppercase;
        font-size: 7.5px;
        letter-spacing: 0.2px;
        white-space: nowrap;
    }
    .kartu-countdown-label-desktop { display: none; }
    .kartu-countdown-time {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-weight: 900;
        white-space: nowrap;
    }

    .kartu-cart-wrap {
        position: absolute;
        top: 10px;
        right: 10px;
        z-index: 20;
    }
    .kartu-cart-btn {
        width: 30px;
        height: 30px;
        border-radius: 9999px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #e2e8f0;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
        transition: all 0.2s ease;
    }
    .kartu-cart-btn svg {
        width: 14px;
        height: 14px;
    }

    @media (min-width: 640px) {
        .kartu-badge-wrap { top: 14px; left: 14px; }
        .kartu-countdown-badge { font-size: 9px; padding: 2.5px 7px; gap: 4px; }
        .kartu-countdown-icon { width: 11px; height: 11px; }
        .kartu-countdown-label { font-size: 8.5px; }
        .kartu-countdown-label-desktop { display: inline; }
        .kartu-cart-wrap { top: 14px; right: 14px; }
        .kartu-cart-btn { width: 34px; height: 34px; }
        .kartu-cart-btn svg { width: 16px; height: 16px; }
    }

    @keyframes kartu-detak {
        0%, 100% { transform: scale(1); }
        50%      { transform: scale(1.18); }
    }
</style>

<script>
    if (typeof window.discountCountdown === 'undefined') {
        window.discountCountdown = function discountCountdown(endsAtTimestamp) {
            return {
                display: '',
                expired: false,
                _timer: null,
                init() {
                    this._update();
                    this._timer = setInterval(() => this._update(), 1000);
                },
                _update() {
                    const now = Math.floor(Date.now() / 1000);
                    const diff = endsAtTimestamp - now;
                    if (diff <= 0) {
                        this.expired = true;
                        clearInterval(this._timer);
                        return;
                    }
                    const d = Math.floor(diff / 86400);
                    const h = Math.floor((diff % 86400) / 3600);
                    const m = Math.floor((diff % 3600) / 60);
                    const s = diff % 60;
                    const pad = (n) => String(n).padStart(2, '0');
                    this.display = d > 0 ? (d + 'hr ' + pad(h) + ':' + pad(m)) : (pad(h) + ':' + pad(m) + ':' + pad(s));
                },
            };
        };
    }
</script>
@endonce
