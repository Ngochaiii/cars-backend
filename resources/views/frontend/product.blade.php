{{--
    Trang chi tiết xe — một khuôn cho mọi xe, năm nhóm theo thứ tự mua:

      Tổng quan → Phiên bản & chi phí → Màu & ảnh thực tế → Thông số → Tư vấn

    Xe khác nhau chỉ vì dữ liệu khác nhau. Nhóm nào thiếu dữ liệu thì không
    dựng, và menu nhảy mục cũng không có link tới nó. Cách xếp mục tự đặt vào
    nhóm nằm ở App\Support\ProductPage + config catalog.frontend.product_page.

    Id cũ (#tong-quan, #mau-xe, #phien-ban, #thong-so, #tra-gop, #cau-chuyen,
    id theo tiêu đề mục) vẫn còn, link từ quảng cáo và bài viết không gãy.

    Biến: $product · $sections · $forms · $fuelCalc · $loan · $quickQuote
--}}
@extends('frontend.layout', [
    // Title/description có tháng hiện tại để khớp quảng cáo "… Tháng 12" —
    // quy tắc đầy đủ (token {thang}, độ dài, phụ kiện) nằm ở MonthlyOffer.
    'title'       => \App\Support\MonthlyOffer::title($product),
    'description' => \App\Support\MonthlyOffer::description($product),
    'canonical'   => data_get($product->seo, 'canonical') ?: \App\Support\Url::absolute('product', $product->slug),
    'ogImage'     => \App\Support\Url::asset(data_get($product->seo, 'image') ?: data_get($product->hero, 'src')),
    'ogType'      => 'product',
    'bodyClass'   => 'product-page',
    'jsonld'      => \App\Support\JsonLd::forProduct($product),
])

@section('content')
    @php
        $page = new \App\Support\ProductPage($product, $sections);
        $groups = $page->groups();
        $heroImage = $page->heroImage();
        $priceFrom = $page->priceFrom();

        // Khối mở đầu có tiêu đề RIÊNG, không lặp lại tagline ở màn đầu.
        $introTitle = data_get($product->hero, 'intro_title');
        $intro = data_get($product->hero, 'intro_body') ?: data_get($product->seo, 'description');

        $showColors = catalog_feature('options') && $product->options->isNotEmpty();
        $showVariants = catalog_feature('variants') && $product->variants->isNotEmpty();
        $specRows = collect((array) $product->specs)->flatMap(fn ($g) => $g['rows'] ?? [])
            ->filter(fn ($r) => filled($r['label'] ?? null) && filled($r['value'] ?? null));
        $specFacts = $specRows->isEmpty() ? $page->facts() : collect();
        $hasSpecMedia = filled($product->spec_images) || filled($product->spec_pdf);
        $hasSpecBlock = $specRows->isNotEmpty() || $hasSpecMedia || $specFacts->isNotEmpty();
        if (! catalog_feature('specs')) {
            // Tắt khối thông số thì mục chữ/bảng tự đặt vẫn phải hiện ở đâu đó.
            $groups['media'] = array_merge($groups['media'], $groups['specs']);
            $groups['specs'] = [];
            $hasSpecBlock = false;
        }
        $showSpecs = $hasSpecBlock || filled($groups['specs']);

        $showCost = $showVariants || $priceFrom || $loan || $fuelCalc || ($quickQuote ?? null);
        // Màu xe hiện ngay dưới ảnh xe ở màn đầu; chỉ lùi về thư viện ảnh khi
        // màn đầu không có ảnh tĩnh để đổi màu.
        $colorsInHero = $showColors && ! $page->isVideo() && $page->heroImage();
        $colorsInLibrary = $showColors && ! $colorsInHero;
        $showMedia = $colorsInLibrary || filled($groups['library']) || filled($groups['media']);
        $showAdvice = $forms->isNotEmpty() || filled($groups['advice']);

        $testDriveForm = $forms->firstWhere('key', 'dat-lich-lai-thu');
        $orderForm = $forms->first();
        $brochure = $product->brochure_url ?: catalog_setting('brochure_url');
        $hotline = catalog_setting('hotline');
        // Cùng quy tắc với nút Zalo nổi (floating-contact): khai số thì dựng
        // link zalo.me, khai sẵn đường dẫn thì giữ nguyên.
        $zalo = trim((string) catalog_setting('zalo'));
        $zaloUrl = $zalo === '' ? null
            : (preg_match('#^https?://#', $zalo) ? $zalo : 'https://zalo.me/'.preg_replace('/\D+/', '', $zalo));

        // "Nhận giá lăn bánh" đi đúng luồng /dat-coc như nút "Báo giá" cũ —
        // cùng form, cùng nơi nhận khách, cùng chuyển đổi Google Ads.
        $quoteUrl = Route::has('booking')
            ? route('booking', ['xe' => $product->slug])
            : ($orderForm ? '#form-'.$orderForm->key : null);
        $testDriveUrl = Route::has('booking')
            ? route('booking', ['xe' => $product->slug, 'hinh-thuc' => 'dat-lich-lai-thu'])
            : ($testDriveForm ? '#form-'.$testDriveForm->key : null);
        $bookingUrl = $quoteUrl;

        // Menu nhảy mục sinh từ đúng những nhóm đang dựng.
        $navItems = array_filter([
            ['tong-quan', 'Tổng quan'],
            $showCost ? ['chi-phi', $product->variants->count() > 1 ? 'Phiên bản & giá' : 'Giá & chi phí'] : null,
            $showMedia ? ['hinh-anh', $colorsInLibrary ? 'Màu & ảnh' : 'Hình ảnh'] : null,
            $showSpecs ? ['thong-so', 'Thông số'] : null,
            $showAdvice ? ['tu-van', 'Tư vấn'] : null,
        ]);
    @endphp

    <article class="product-story pdp" data-product-story>
        <nav class="product-nav" aria-label="Các mục của trang {{ $product->name }}" data-product-nav>
            <div class="wrap product-nav__inner">
                <a class="product-nav__name" href="#tong-quan">{{ $product->name }}</a>
                <div class="product-nav__links">
                    @foreach ($navItems as [$id, $label])
                        <a href="#{{ $id }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
        </nav>

        {{-- ══ 1. Tổng quan ═══════════════════════════════════════════════ --}}
        @include('frontend.partials.hero')

        <div class="wrap">
            <ol class="breadcrumb">
                <li><a href="{{ route('home') }}">Trang chủ</a></li>
                <li><a href="{{ route('products.index') }}">{{ catalog_label('product.plural') }}</a></li>
                @if ($product->category)
                    <li><a href="{{ route('categories.show', $product->category->slug) }}">{{ $product->category->name }}</a></li>
                @endif
                <li>{{ $product->name }}</li>
            </ol>
        </div>

        @if (filled($intro) || filled($introTitle))
            <section class="intro pdp-intro" id="cau-chuyen">
                @if (filled($introTitle))
                    <h2>{{ $introTitle }}</h2>
                @endif
                @if (filled($intro))
                    <p>{{ $intro }}</p>
                @endif
            </section>
        @endif

        @include('frontend.partials.sections', ['sections' => $groups['overview']])

        {{-- ══ 2. Phiên bản & chi phí ═════════════════════════════════════ --}}
        @if ($showCost)
            <div class="pdp-group" id="chi-phi">
                <section class="section pdp-cost story-section" id="phien-ban" data-story-section>
                    <div class="wrap">
                        <div class="section__head">
                            <h2>{{ $product->variants->count() > 1 ? 'Phiên bản và giá '.$product->name : 'Giá '.$product->name }}</h2>
                            <p>Giá bán tại đại lý. Giá lăn bánh gồm thêm phí trước bạ, biển số, đăng kiểm và bảo hiểm, tính theo nơi đăng ký.</p>
                        </div>

                        @if ($showVariants || $priceFrom)
                            @include('frontend.partials.variants')
                        @endif

                        @if ($quickQuote ?? null)
                            <div class="pdp-quote" id="nhan-gia">
                                @include('frontend.partials.quick-quote')
                            </div>
                        @endif
                    </div>
                </section>

                @if ($loan)
                    <section class="section story-section pdp-sub" id="tra-gop" data-story-section>
                        <div class="wrap">
                            <div class="section__head">
                                <h2>Trả góp {{ $product->name }}</h2>
                                <p>Ước tính khoản vay và lãi theo dư nợ giảm dần. Số liệu tham khảo, ngân hàng duyệt mới là số chính thức.</p>
                            </div>
                            @include('frontend.partials.loan-calculator', ['product' => $product, 'loan' => $loan])
                        </div>
                    </section>
                @endif

                @if (catalog_feature('fuel_calc') && $fuelCalc)
                    <section class="section story-section pdp-sub" id="chi-phi-sac" data-story-section>
                        <div class="wrap">
                            <div class="section__head">
                                <h2>Chi phí sạc so với xe xăng</h2>
                                <p>Số liệu tham khảo, không phải báo giá chính thức.</p>
                            </div>
                            @include('frontend.partials.fuel-calculator', ['product' => $product, 'fuelCalc' => $fuelCalc])
                        </div>
                    </section>
                @endif
            </div>
        @endif

        {{-- ══ 3. Màu & ảnh thực tế ═══════════════════════════════════════ --}}
        @if ($showMedia)
            <div class="pdp-group" id="hinh-anh">
                @if ($colorsInLibrary || filled($groups['library']))
                    <section class="section pdp-media story-section block--tint" @if ($colorsInLibrary) id="mau-xe" @endif data-story-section>
                        <div class="wrap">
                            <div class="section__head">
                                <h2>{{ $colorsInLibrary ? 'Màu xe và ảnh thực tế' : 'Ảnh thực tế' }}</h2>
                            </div>
                            @include('frontend.partials.product-library', ['library' => $groups['library'], 'colorsInLibrary' => $colorsInLibrary])
                        </div>
                    </section>
                @endif

                @include('frontend.partials.sections', ['sections' => $groups['media']])
            </div>
        @endif

        {{-- ══ 4. Thông số ════════════════════════════════════════════════ --}}
        @if ($showSpecs)
            <div class="pdp-group" id="thong-so">
                @if ($hasSpecBlock)
                <section class="section product-specs story-section" data-story-section>
                    <div class="wrap">
                        <div class="section__head"><h2>{{ catalog_label('specs') }} {{ $product->name }}</h2></div>

                        @if ($specRows->isNotEmpty())
                            @include('frontend.partials.specs', [
                                'specs' => $product->specs,
                                'notes' => $product->spec_notes ?? [],
                            ])
                        @elseif ($specFacts->isNotEmpty())
                            {{-- Chưa có bảng thông số dạng chữ: dùng các chỉ số
                                 nổi bật đã kiểm, bảng ảnh/PDF bên dưới là tài
                                 liệu đầy đủ. --}}
                            <dl class="spec-flat">
                                @foreach ($specFacts as $f)
                                    <div><dt>{{ $f['label'] }}</dt><dd>{{ $f['value'] }} {{ $f['unit'] }}</dd></div>
                                @endforeach
                            </dl>
                        @endif

                        @if ($hasSpecMedia)
                            <h3 class="pdp-ref">Tài liệu tham khảo</h3>
                            @include('frontend.partials.spec-media', [
                                'specImages' => $product->spec_images ?? [],
                                'specPdf' => $product->spec_pdf,
                                'specPdfLabel' => $product->spec_pdf_label,
                            ])
                        @endif

                        @if ($brochure)
                            <div class="spec-actions">
                                <a class="btn btn--outline-accent" href="{{ $brochure }}" rel="noopener" target="_blank">Tải brochure</a>
                            </div>
                        @endif

                        <p class="specs__note">
                            (*) Thông số và hình ảnh mang tính minh họa. Quãng đường di chuyển tính theo chu trình
                            kiểm định, thực tế thay đổi tùy tốc độ, nhiệt độ, địa hình, tải trọng và thói quen lái.
                        </p>
                    </div>
                </section>
                @endif

                @include('frontend.partials.sections', ['sections' => $groups['specs']])
            </div>
        @endif

        {{-- ══ 5. Tư vấn ══════════════════════════════════════════════════ --}}
        @if ($showAdvice)
            <div class="pdp-group" id="tu-van">
                @include('frontend.partials.sections', ['sections' => $groups['advice']])

                {{-- Form(s) cuối trang: khoá khai ở config('catalog.frontend.product_forms'). --}}
                @foreach ($forms as $f)
                    <section class="section product-lead story-section" data-story-section>
                        <div class="wrap">
                            <div class="section__head" style="text-align:center">
                                <h2>{{ $f->name }}</h2>
                                <p style="margin-inline:auto">{{ $f->description ?: 'Để lại thông tin, tư vấn viên sẽ liên hệ lại.' }}</p>
                            </div>
                            @include('frontend.partials.lead-form', ['form' => $f, 'product' => $product])
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- ── Thanh hành động dính đáy: thanh cố định DUY NHẤT của trang ─── --}}
        @if ($quoteUrl)
            <div class="order-bar" aria-label="Liên hệ nhanh" data-story-cta>
                <div class="wrap order-bar__inner">
                    <div class="order-bar__info">
                        <div class="order-bar__thumb">
                            @if ($heroImage)
                                <x-img :src="$heroImage" alt="" aria-hidden="true" sizes="120px" />
                            @endif
                        </div>
                        <div>
                            <div class="order-bar__name">{{ $product->name }}</div>
                            @if ($priceFrom)
                                <div class="order-bar__price">Giá bán từ {{ catalog_money_short($priceFrom) }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="order-bar__actions">
                        @if (filled($hotline) || $zaloUrl)
                            <span class="order-bar__contact">
                                @if (filled($hotline))
                                    <a class="order-bar__call" href="tel:{{ preg_replace('/\s+/', '', $hotline) }}"
                                       aria-label="Gọi {{ $hotline }}">Gọi</a>
                                @endif
                                @if ($zaloUrl)
                                    <a class="order-bar__zalo" href="{{ $zaloUrl }}" target="_blank" rel="noopener noreferrer"
                                       aria-label="Nhắn Zalo">Zalo</a>
                                @endif
                            </span>
                        @endif
                        @if ($testDriveUrl)
                            <a class="btn btn--outline order-bar__test" href="{{ $testDriveUrl }}">Đăng ký lái thử</a>
                        @endif
                        <a class="btn btn--accent" href="{{ $quoteUrl }}">{{ catalog_label('cta.quote', 'Nhận giá lăn bánh') }}</a>
                    </div>
                </div>
            </div>
        @endif
    </article>
@endsection
