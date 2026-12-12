{{--
    Cột thông tin mua xe ở màn đầu: xe gì · giá từ bao nhiêu · những phiên
    bản nào · bấm đâu để nhận giá lăn bánh.

    Ba loại giá không trộn lẫn:
      - giá bán (giá đại lý đang bán, có thể là giá ưu đãi tháng)
      - giá niêm yết (price_original, gạch ngang, chỉ khi cao hơn giá bán)
      - giá lăn bánh: KHÔNG in số — phụ thuộc phí trước bạ, biển, bảo hiểm của
        từng khách, nên là thứ khách nhận qua nút chính.

    Thông số nổi bật lấy từ ProductPage::facts() — đã bỏ con số mâu thuẫn đơn
    vị với nội dung trang (VD 562 kW / 562 km) cho tới khi có người xác minh.
--}}
@php
    $monthly = \App\Support\MonthlyOffer::appliesTo($product);
    $priceNow = $page->priceFrom();
    $priceListed = $page->priceListed();
    $trimList = $product->variants->filter(fn ($v) => filled($v->name))->values();
    $facts = $page->facts()->take(3);
    $heroOffers = $monthly ? \App\Support\MonthlyOffer::offersFor($product) : [];
    $shortName = fn ($v) => trim(preg_replace('/^'.preg_quote(trim(str_ireplace('VinFast', '', $product->name)), '/').'\s*/iu', '', \App\Support\ProductPage::cleanName($v->name))) ?: \App\Support\ProductPage::cleanName($v->name);
@endphp

<div class="pdp-summary">
    <div class="pdp-summary__id">
        @if ($product->category?->name)
            <p class="pdp-summary__kicker">{{ $product->category->name }}</p>
        @endif

        {{-- Tên xe là h1 duy nhất của trang. --}}
        <h1>{{ $product->name }}</h1>

        @if (filled($product->tagline) && $product->tagline !== $product->name)
            <p class="pdp-summary__tagline">{{ $product->tagline }}</p>
        @endif
    </div>

    <div class="pdp-price">
        @if ($priceNow)
            <span class="pdp-price__label">
                {{-- "Giá tháng 12/2026" khớp chữ quảng cáo "Giá … Tháng 12". --}}
                {{ $monthly ? 'Giá '.\App\Support\MonthlyOffer::long() : 'Giá khởi điểm' }}
            </span>
            <strong class="pdp-price__now">@if ($trimList->count() > 1)<small>từ</small> @endif{{ catalog_money_short($priceNow) }}</strong>
            @if ($priceListed)
                <span class="pdp-price__listed">Niêm yết <s>{{ catalog_money_short($priceListed) }}</s></span>
            @endif
            <span class="pdp-price__note">Chưa gồm phí lăn bánh (trước bạ, biển số, bảo hiểm…)</span>
        @else
            <span class="pdp-price__label">{{ $monthly ? 'Giá '.\App\Support\MonthlyOffer::long() : 'Giá bán' }}</span>
            <strong class="pdp-price__now">Liên hệ báo giá</strong>
        @endif
    </div>

    <div class="pdp-summary__actions">
        @if (Route::has('booking'))
            <a class="btn btn--accent" href="{{ $quoteUrl }}">{{ catalog_label('cta.quote', 'Nhận giá lăn bánh') }}</a>
            <a class="btn btn--outline" href="{{ $testDriveUrl }}">Đăng ký lái thử</a>
        @else
            @foreach ($forms as $i => $hf)
                <a class="btn {{ $i === 0 ? 'btn--accent' : 'btn--outline' }}" href="#form-{{ $hf->key }}">{{ $hf->name }}</a>
            @endforeach
        @endif
    </div>

    @if ($trimList->count() > 1 && $showVariants)
        <a class="pdp-trimline" href="#phien-ban">
            <span class="pdp-trimline__count">{{ $trimList->count() }} phiên bản</span>
            <span class="pdp-trimline__list">
                @foreach ($trimList as $v)
                    <span>{{ $shortName($v) }}@if ($v->price) <b>{{ catalog_money_short($v->price) }}</b>@endif</span>
                @endforeach
            </span>
            <span class="pdp-trimline__go">So sánh <span aria-hidden="true">↓</span></span>
        </a>
    @endif

    @if ($facts->isNotEmpty())
        <dl class="pdp-facts">
            @foreach ($facts as $f)
                <div>
                    <dt>{{ $f['label'] }}</dt>
                    <dd>{{ $f['value'] }}@if ($f['unit']) <small>{{ $f['unit'] }}</small>@endif</dd>
                </div>
            @endforeach
        </dl>
    @endif

    {{-- Nhóm phụ: Gọi và Zalo. Link zalo.me / tel: nên frontend.js vẫn tự
         đếm chuyển đổi như trước. --}}
    @if ($zaloUrl || filled($hotline))
        <p class="pdp-contact">
            <span>Hỏi nhanh:</span>
            @if (filled($hotline))
                <a href="tel:{{ preg_replace('/\s+/', '', $hotline) }}">Gọi {{ $hotline }}</a>
            @endif
            @if ($zaloUrl)
                <a class="{{ $monthly ? 'hero__zalo' : '' }}" href="{{ $zaloUrl }}" target="_blank" rel="noopener noreferrer">{{ $monthly ? 'Nhận bảng lăn bánh qua Zalo' : 'Nhắn Zalo' }}</a>
            @endif
        </p>
    @endif

    {{-- Lời dẫn dài (hero.lede) xuống cuối cột: không đẩy giá và nút. --}}
    @if (filled(data_get($product->hero, 'lede')))
        <p class="pdp-summary__lede">{{ data_get($product->hero, 'lede') }}</p>
    @endif

    @if ($heroOffers)
        <ul class="pdp-offers" aria-label="Ưu đãi đang áp dụng">
            @foreach ($heroOffers as $offer)
                <li>
                    <span>{{ $offer['text'] }}</span>
                    <small>Chương trình đến {{ $offer['until'] }}</small>
                </li>
            @endforeach
        </ul>
    @endif
</div>
