@php
    $rawSlides = \Illuminate\Support\Facades\DB::table('website_settings')
        ->where('key', 'hero_3d_slides')
        ->value('value');
    $decoded = json_decode($rawSlides ?: '[]', true) ?: [];

    $productIds = array_values(array_unique(array_filter(array_map(fn ($s) => (int) ($s['product_id'] ?? 0), $decoded))));
    $productsMap = count($productIds)
        ? \App\Models\Product::query()
            ->whereIn('id', $productIds)
            ->with(['category', 'activeDiscount', 'variants.activeDiscount'])
            ->get()
            ->keyBy('id')
        : collect();

    $palettes = [
        'red' => [
            'accent' => '#e11d48',
            'glow'   => 'rgba(225, 29, 72, 0.55)',
            'bg'     => 'radial-gradient(circle at 50% 42%, rgba(190, 18, 60, 0.42) 0%, rgba(15, 23, 42, 0.35) 45%, #07090f 78%)',
        ],
        'blue' => [
            'accent' => '#3b82f6',
            'glow'   => 'rgba(59, 130, 246, 0.55)',
            'bg'     => 'radial-gradient(circle at 50% 42%, rgba(37, 99, 235, 0.42) 0%, rgba(15, 23, 42, 0.35) 45%, #07090f 78%)',
        ],
        'amber' => [
            'accent' => '#f59e0b',
            'glow'   => 'rgba(245, 158, 11, 0.55)',
            'bg'     => 'radial-gradient(circle at 50% 42%, rgba(217, 119, 6, 0.42) 0%, rgba(15, 23, 42, 0.35) 45%, #07090f 78%)',
        ],
        'emerald' => [
            'accent' => '#10b981',
            'glow'   => 'rgba(16, 185, 129, 0.55)',
            'bg'     => 'radial-gradient(circle at 50% 42%, rgba(5, 150, 105, 0.40) 0%, rgba(15, 23, 42, 0.35) 45%, #07090f 78%)',
        ],
        'purple' => [
            'accent' => '#a855f7',
            'glow'   => 'rgba(168, 85, 247, 0.55)',
            'bg'     => 'radial-gradient(circle at 50% 42%, rgba(147, 51, 234, 0.40) 0%, rgba(15, 23, 42, 0.35) 45%, #07090f 78%)',
        ],
    ];

    $stageItems = [];
    foreach ($decoded as $slide) {
        $prod = $productsMap->get((int) ($slide['product_id'] ?? 0));
        if (! $prod || empty($slide['image'])) {
            continue;
        }
        $vFirst = $prod->variants->firstWhere('stock', '>', 0) ?? $prod->variants->first();
        $oriPrice = (float) ($vFirst?->final_price ?? $prod->base_price ?? 0);
        $finalPrice = (float) ($vFirst?->effective_price ?? $prod->effective_price ?? $oriPrice);
        $hemat = max(0, $oriPrice - $finalPrice);
        $hasDisc = $hemat > 0 && $finalPrice < $oriPrice;
        $pal = $palettes[$slide['accent'] ?? 'red'] ?? $palettes['red'];

        $stageItems[] = [
            'tag'    => strtoupper((string) ($prod->category?->name ?? 'RECORD SHOES')),
            'title'  => $prod->name,
            'sub'    => ! empty($slide['subtitle']) ? $slide['subtitle'] : '100% Barang Original • Lebih Murah dari Shopee & TikTok',
            'price'  => 'Rp ' . number_format($finalPrice, 0, ',', '.'),
            'old'    => $hasDisc ? ('Rp ' . number_format($oriPrice, 0, ',', '.')) : '',
            'hemat'  => $hasDisc ? ('Hemat Rp ' . number_format($hemat, 0, ',', '.')) : '',
            'url'    => route('products.show', $prod->slug),
            'img'    => \App\Models\Product::storageUrl($slide['image']),
            'accent' => $pal['accent'],
            'glow'   => $pal['glow'],
            'bg'     => $pal['bg'],
        ];
    }
@endphp

@if(count($stageItems) > 0)
<section id="hero3dStage" data-track-section="hero_banner" data-track-label="Hero 3D Stage"
    class="hero3d-stage relative mb-10 select-none overflow-hidden bg-[#07090f] text-white">
    <style>
        .hero3d-stage { min-height: 540px; padding: 28px 16px 32px; display: flex; flex-direction: column; justify-content: center; }
        .hero3d-spotlight { position: absolute; inset: 0; pointer-events: none; transition: background 0.7s ease; z-index: 0; }
        .hero3d-viewport { position: relative; z-index: 5; width: 100%; max-width: 1120px; height: 320px; margin: 0 auto; perspective: 1200px; display: flex; align-items: center; justify-content: center; cursor: grab; }
        .hero3d-viewport:active { cursor: grabbing; }
        .hero3d-slide { position: absolute; width: 370px; height: 300px; display: flex; align-items: center; justify-content: center; transition: transform 0.65s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.55s ease, filter 0.55s ease; transform-style: preserve-3d; will-change: transform, opacity; }
        .hero3d-slide-inner { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; }
        .hero3d-slide.is-active .hero3d-slide-inner { animation: hero3dFloat 3.8s ease-in-out infinite; }
        @keyframes hero3dFloat {
            0%, 100% { transform: translateY(0px) rotate(-2deg); }
            50% { transform: translateY(-14px) rotate(1.5deg); }
        }
        .hero3d-slide img { width: 100%; height: 100%; object-fit: contain; display: block; pointer-events: none; filter: drop-shadow(0 26px 20px rgba(0, 0, 0, 0.85)); }
        .hero3d-nav { position: absolute; top: 50%; transform: translateY(-50%); z-index: 20; width: 42px; height: 42px; border-radius: 50%; border: none; background: #fff; color: #0f172a; font-size: 22px; font-weight: 800; cursor: pointer; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 26px rgba(0, 0, 0, 0.5); transition: transform 0.2s ease; }
        .hero3d-nav:hover { transform: translateY(-50%) scale(1.08); }
        .hero3d-prev { left: max(10px, calc(50% - 265px)); }
        .hero3d-next { right: max(10px, calc(50% - 265px)); }
        .hero3d-podium { position: relative; z-index: 3; width: 320px; height: 66px; margin: -24px auto 0; pointer-events: none; }
        .hero3d-podium-top { width: 100%; height: 38px; border-radius: 50%; background: radial-gradient(ellipse at center, #1e293b 0%, #090d16 70%, #05070c 100%); border: 2px solid var(--h3d-accent, #e11d48); box-shadow: 0 0 30px var(--h3d-glow, rgba(225, 29, 72, 0.55)); transition: border-color 0.6s ease, box-shadow 0.6s ease; }
        .hero3d-podium-base { width: 100%; height: 36px; margin-top: -19px; background: linear-gradient(180deg, #0b101d 0%, #05070c 100%); border-radius: 0 0 50% 50% / 0 0 22px 22px; }
        @media (max-width: 640px) {
            .hero3d-stage { min-height: 460px; padding: 18px 12px 24px; }
            .hero3d-viewport { height: 230px; }
            .hero3d-slide { width: 250px; height: 210px; }
            .hero3d-prev { left: 4px; width: 36px; height: 36px; font-size: 18px; }
            .hero3d-next { right: 4px; width: 36px; height: 36px; font-size: 18px; }
            .hero3d-podium { width: 220px; }
        }
    </style>

    <div class="hero3d-spotlight" id="h3dSpotlight"></div>

    <div class="relative z-10 w-full max-w-6xl mx-auto">
        <div class="hero3d-viewport" id="h3dViewport">
            @if(count($stageItems) > 1)
                <button type="button" class="hero3d-nav hero3d-prev" id="h3dPrev" aria-label="Sebelumnya">&#8249;</button>
                <button type="button" class="hero3d-nav hero3d-next" id="h3dNext" aria-label="Berikutnya">&#8250;</button>
            @endif
        </div>

        <div class="hero3d-podium" id="h3dPodium">
            <div class="hero3d-podium-top"></div>
            <div class="hero3d-podium-base"></div>
        </div>

        <div class="relative z-10 text-center -mt-2 max-w-xl mx-auto px-2">
            <p class="text-[11px] font-extrabold tracking-[0.16em] uppercase text-amber-400" id="h3dTag"></p>
            <h2 class="mt-1 text-xl sm:text-3xl font-black uppercase tracking-tight leading-tight line-clamp-2" id="h3dTitle"></h2>
            <p class="mt-1.5 text-xs sm:text-sm text-slate-300" id="h3dSub"></p>

            <div class="mt-3 inline-flex flex-wrap items-center justify-center gap-2 rounded-full bg-slate-900/80 border border-white/15 px-4 py-1.5 backdrop-blur-sm">
                <span class="text-base sm:text-lg font-black text-white" id="h3dPrice"></span>
                <span class="text-xs text-slate-400 line-through hidden" id="h3dOld"></span>
                <span class="rounded-full bg-rose-500/20 border border-rose-400/40 text-rose-200 px-2 py-0.5 text-[10px] font-bold hidden" id="h3dHemat"></span>
            </div>

            <div class="mt-4 flex items-center justify-center gap-3">
                <a href="#" id="h3dLink"
                    class="inline-flex items-center gap-2 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs sm:text-sm font-extrabold tracking-wide px-6 py-2.5 shadow-lg transition hover:-translate-y-0.5">
                    <span>LIHAT PRODUK</span>
                    <i class="fas fa-arrow-right text-xs"></i>
                </a>
            </div>

            @if(count($stageItems) > 1)
                <div class="mt-4 flex items-center justify-center gap-2" id="h3dDots"></div>
            @endif
        </div>
    </div>

    <script>
        (function () {
            const items = @json($stageItems);
            if (!items.length) return;

            let active = 0;
            const viewport = document.getElementById('h3dViewport');
            const spotlight = document.getElementById('h3dSpotlight');
            const podium = document.getElementById('h3dPodium');
            const dotsWrap = document.getElementById('h3dDots');

            const slideEls = items.map((item, idx) => {
                const el = document.createElement('div');
                el.className = 'hero3d-slide';
                el.innerHTML = `<div class="hero3d-slide-inner"><img src="${item.img}" alt="${item.title.replace(/"/g, '&quot;')}"></div>`;
                el.addEventListener('click', () => {
                    if (idx !== active) { active = idx; render(); }
                    else { window.location.href = item.url; }
                });
                viewport.appendChild(el);

                if (dotsWrap) {
                    const dot = document.createElement('button');
                    dot.type = 'button';
                    dot.className = 'h-2 rounded-full transition-all duration-300 bg-white/30 w-2';
                    dot.addEventListener('click', () => { active = idx; render(); });
                    dotsWrap.appendChild(dot);
                }
                return el;
            });

            function render() {
                const n = items.length;
                const isMobile = window.innerWidth <= 640;
                const gapX = isMobile ? 185 : 320;

                slideEls.forEach((el, idx) => {
                    let offset = idx - active;
                    if (n > 2) {
                        if (offset > n / 2) offset -= n;
                        if (offset < -n / 2) offset += n;
                    }
                    el.classList.toggle('is-active', offset === 0);

                    if (offset === 0) {
                        el.style.transform = 'translateX(0px) translateZ(90px) rotateY(0deg) scale(1)';
                        el.style.opacity = '1';
                        el.style.zIndex = '10';
                        el.style.filter = 'brightness(1)';
                    } else if (Math.abs(offset) === 1) {
                        const dir = offset > 0 ? 1 : -1;
                        el.style.transform = `translateX(${dir * gapX}px) translateZ(-120px) rotateY(${-dir * 28}deg) scale(0.75)`;
                        el.style.opacity = '0.72';
                        el.style.zIndex = '5';
                        el.style.filter = 'brightness(0.62)';
                    } else {
                        const dir = offset > 0 ? 1 : -1;
                        el.style.transform = `translateX(${dir * gapX * 1.65}px) translateZ(-260px) rotateY(${-dir * 42}deg) scale(0.55)`;
                        el.style.opacity = '0';
                        el.style.zIndex = '1';
                        el.style.filter = 'brightness(0.4)';
                    }
                });

                const cur = items[active];
                spotlight.style.background = cur.bg;
                podium.style.setProperty('--h3d-accent', cur.accent);
                podium.style.setProperty('--h3d-glow', cur.glow);
                document.getElementById('h3dTag').textContent = cur.tag;
                document.getElementById('h3dTitle').textContent = cur.title;
                document.getElementById('h3dSub').textContent = cur.sub;
                document.getElementById('h3dPrice').textContent = cur.price;

                const oldEl = document.getElementById('h3dOld');
                const hematEl = document.getElementById('h3dHemat');
                oldEl.textContent = cur.old;
                oldEl.classList.toggle('hidden', !cur.old);
                hematEl.textContent = cur.hemat;
                hematEl.classList.toggle('hidden', !cur.hemat);
                document.getElementById('h3dLink').href = cur.url;

                if (dotsWrap) {
                    [...dotsWrap.children].forEach((d, i) => {
                        d.className = i === active
                            ? 'h-2 rounded-full transition-all duration-300 bg-white w-7'
                            : 'h-2 rounded-full transition-all duration-300 bg-white/30 w-2';
                    });
                }
            }

            const next = () => { active = (active + 1) % items.length; render(); };
            const prev = () => { active = (active - 1 + items.length) % items.length; render(); };

            const btnNext = document.getElementById('h3dNext');
            const btnPrev = document.getElementById('h3dPrev');
            if (btnNext) btnNext.addEventListener('click', next);
            if (btnPrev) btnPrev.addEventListener('click', prev);

            let startX = null;
            viewport.addEventListener('pointerdown', (e) => { startX = e.clientX; });
            viewport.addEventListener('pointerup', (e) => {
                if (startX === null) return;
                const dx = e.clientX - startX;
                if (items.length > 1) {
                    if (dx < -45) next();
                    else if (dx > 45) prev();
                }
                startX = null;
            });

            window.addEventListener('resize', render);
            render();
        })();
    </script>
</section>
@endif
