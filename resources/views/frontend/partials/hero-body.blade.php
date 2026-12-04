{{--
    Khối nhận diện và thao tác chính của trang chi tiết xe.

    Nằm riêng vì có hai chỗ dùng: đè lên ảnh (mặc định), hoặc xuống dưới banner
    khi xe bật "chỉ hiện ảnh" — lúc đó ảnh không bị phủ tối, chữ vẫn còn đủ.
--}}
<div class="hero__inner {{ ($bareHero ?? false) ? 'hero__inner--summary' : '' }}">
    <div class="hero__identity">
        <span class="eyebrow">
            {{ $product->category?->name ?: 'Khám phá dòng xe' }}
        </span>

        {{-- Tên xe là thông tin nhận diện quan trọng nhất và cũng là h1 duy
             nhất của trang; tagline trở thành lời hứa sản phẩm ở ngay dưới. --}}
        <h1>{{ $product->name }}</h1>

        @if (filled($product->tagline) && $product->tagline !== $product->name)
            <p class="hero__tagline">{{ $product->tagline }}</p>
        @endif

        @if ($lede)
            <p class="hero__lede">{{ $lede }}</p>
        @endif
    </div>

    @php
        // "Giá tháng 12/2026" khớp quảng cáo "Giá … Tháng 12" và tự đổi khi
        // sang tháng. Phụ kiện / tắt tính năng thì giữ nhãn cũ.
        $monthly = \App\Support\MonthlyOffer::appliesTo($product);
    @endphp
    <div class="hero__commerce">
        @if ($priceNow)
            {{-- Con số rút gọn giúp đọc nhanh; giá đầy đủ vẫn nằm ở phần phiên bản. --}}
            <div class="hero__price">
                <span class="hero__price-label">{{ $monthly ? 'Giá '.\App\Support\MonthlyOffer::long() : 'Giá khởi điểm' }}</span>
                <span class="hero__price-now">{{ catalog_money_short($priceNow) }}</span>
                @if ($priceWas && $priceWas > $priceNow)
                    <span class="hero__price-was">{{ catalog_money_short($priceWas) }}</span>
                @endif
            </div>
        @elseif ($monthly)
            {{-- Chưa có giá: vẫn nói đúng tháng, không bao giờ in "0 đ". --}}
            <div class="hero__price">
                <span class="hero__price-label">Giá {{ \App\Support\MonthlyOffer::long() }}</span>
                <span class="hero__price-now">Liên hệ báo giá</span>
            </div>
        @endif

        @php
            // Ưu đãi người bán nhập ở admin "Ưu đãi tháng"; hết hạn là tự ẩn.
            $heroOffers = $monthly ? \App\Support\MonthlyOffer::offersFor($product) : [];
        @endphp
        @if ($heroOffers)
            <ul class="hero__offers" aria-label="Ưu đãi đang áp dụng">
                @foreach ($heroOffers as $offer)
                    <li class="hero__offer">
                        <span>{{ $offer['text'] }}</span>
                        <span class="hero__offer-until">đến {{ $offer['until'] }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="hero__cta-cluster">
            <div class="hero__actions">
                @if (Route::has('booking'))
                    <a class="btn btn--accent" href="{{ route('booking', ['xe' => $product->slug]) }}">
                        <span>{{ catalog_label('cta.deposit') }}</span>
                        <span class="hero__action-icon" aria-hidden="true">→</span>
                    </a>
                    <a class="btn btn--ghost"
                       href="{{ route('booking', ['xe' => $product->slug, 'hinh-thuc' => 'dat-lich-lai-thu']) }}">Đăng ký lái thử</a>
                @else
                    @foreach ($heroForms ?? [] as $i => $hf)
                        <a class="btn {{ $i === 0 ? 'btn--accent' : 'btn--ghost' }}" href="#form-{{ $hf->key }}">{{ $hf->name }}</a>
                    @endforeach
                @endif
            </div>

            {{-- Khách vào từ quảng cáo hay xem giá xong là đi. Lời mời cụ thể
                 "nhận bảng lăn bánh qua Zalo" cho họ lý do liên hệ, một chạm là
                 mở Zalo. Link zalo.me nên frontend.js tự đếm làm chuyển đổi.
                 $zaloUrl dựng sẵn ở product.blade.php. --}}
            @php $heroZalo = $monthly ? ($zaloUrl ?? null) : null; @endphp
            @if ($heroZalo || filled($heroHotline ?? null))
                <div class="hero__contact-row">
                    @if ($heroZalo)
                        <a class="hero__zalo" href="{{ $heroZalo }}" target="_blank" rel="noopener noreferrer">
                            <span class="hero__zalo-mark" aria-hidden="true">Zalo</span>
                            <span>Nhận bảng lăn bánh qua Zalo</span>
                        </a>
                    @endif

                    @if (filled($heroHotline ?? null))
                        <a class="hero__support" href="tel:{{ preg_replace('/\s+/', '', $heroHotline) }}"
                           aria-label="Gọi tư vấn {{ $heroHotline }}">
                            <span>Cần tư vấn nhanh?</span>
                            <strong>{{ $heroHotline }}</strong>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($quickQuote ?? null)
        @include('frontend.partials.quick-quote')
    @endif
</div>
