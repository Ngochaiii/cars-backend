{{--
    Màn hình đầu trang chi tiết xe — một khuôn cho mọi xe.

    Desktop hai cột: ảnh xe một bên, thông tin mua xe một bên (tên, giá từ,
    phiên bản, tối đa 3 thông số đã kiểm, hai nút). Mobile: ảnh gọn → tên →
    giá → nút chính, rồi mới tới phần còn lại.

    Khung ảnh có tỉ lệ cố định nên trang không nhảy khi ảnh tải; ảnh chưa tải
    hay lỗi thì cột chữ vẫn đọc và bấm được.

    Banner chiến dịch (ảnh có chữ, khổ ngang) không còn chiếm màn đầu: nó
    xuống ngay dưới, chạy băng chuyền như trước. Ảnh hero vẫn là ảnh chia sẻ
    mạng xã hội và ảnh thu nhỏ ở thanh hành động.

    Biến: $product · $page (App\Support\ProductPage) và các biến của product.blade.php
--}}
@php
    $heroImg = $page->heroImage();
    $heroMobile = $page->heroMobileImage();
    $heroVideo = $page->isVideo() ? \App\Support\Media::embed(data_get($product->hero, 'src')) : null;
    $banners = $page->banners();

    // Màu xe nằm ngay dưới ảnh xe: bấm màu có ảnh riêng thì đổi ảnh tại chỗ.
    // Màu chưa có ảnh vẫn hiện tên, kèm lời ghi rõ ảnh đang là màu khác —
    // không tô màu giả lên ảnh.
    $heroColors = ($showColors ?? false) && ! $heroVideo && $heroImg ? $product->options->values() : collect();
@endphp

<section class="pdp-hero" id="tong-quan" data-story-hero>
    <div class="wrap pdp-hero__grid">
        <div class="pdp-hero__visual" @if ($heroColors->isNotEmpty()) id="mau-xe" data-hero-colors @endif>
        <div class="pdp-hero__media {{ $heroImg || $heroVideo ? '' : 'pdp-hero__media--empty' }}" data-hero-colors-stage>
            @if ($heroVideo && \App\Support\Media::isFile($heroVideo))
                <video src="{{ $heroVideo }}" @if ($heroImg) poster="{{ $heroImg }}" @endif autoplay muted loop playsinline></video>
            @elseif ($heroVideo)
                <iframe src="{{ $heroVideo }}" title="{{ $product->name }}" loading="lazy" allowfullscreen></iframe>
            @elseif ($heroImg)
                <picture>
                    @if ($heroMobile)
                        <source media="(max-width: 680px)" srcset="{{ $heroMobile }}">
                    @endif
                    <x-img :src="$heroImg" :alt="$product->name" sizes="(max-width: 960px) 100vw, 56vw" eager />
                </picture>
            @else
                <span aria-hidden="true">{{ $product->name }}</span>
            @endif
        </div>

        @if ($heroColors->isNotEmpty())
            <div class="pdp-colors">
                <p class="pdp-colors__label" aria-live="polite">
                    <span data-hero-color-name>{{ $heroColors->count() }} màu</span>
                    <small data-hero-color-note hidden>Chưa có ảnh màu này, ảnh đang là màu khác</small>
                </p>
                <ul class="pdp-colors__list" role="list">
                    @foreach ($heroColors as $c)
                        @php $cImg = catalog_image($c->image); @endphp
                        <li>
                            <button type="button" class="pdp-colors__chip" aria-pressed="false"
                                    data-hero-color="{{ $c->name }}"
                                    @if ($cImg)
                                        data-hero-color-src="{{ $cImg }}"
                                        data-hero-color-srcset="{{ \App\Support\Media::srcset($c->image) }}"
                                    @endif
                                    title="{{ $c->name }}">
                                <span class="pdp-colors__dot"
                                      @if ($c->hex) style="background-color: {{ $c->hex }}"
                                      @elseif ($cImg) style="background-image: url('{{ $cImg }}')" @endif
                                      aria-hidden="true"></span>
                                <span class="sr-only">{{ $c->name }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        </div>

        <div class="pdp-hero__body">
            @include('frontend.partials.hero-body')
        </div>
    </div>
</section>

@if ($banners->isNotEmpty())
    <section class="pdp-campaign" aria-label="Chương trình đang áp dụng" @if ($banners->count() > 1) data-gallery @endif>
        <div class="wrap">
            <div class="pdp-campaign__stage">
                @foreach ($banners as $i => $b)
                    <x-img class="pdp-campaign__shot {{ $i === 0 ? 'is-on' : '' }}"
                           data-gal-slide data-gal-title="{{ $b['label'] }}"
                           :src="$b['src']" :alt="$b['label']"
                           aria-hidden="{{ $i === 0 ? 'false' : 'true' }}"
                           sizes="(max-width: 1360px) 100vw, 1360px" />
                @endforeach
            </div>

            @if ($banners->count() > 1)
                <div class="pdp-campaign__bar">
                    <div class="hero__gal-dots">
                        @foreach ($banners as $i => $b)
                            <button type="button" class="hero__gal-dot {{ $i === 0 ? 'is-on' : '' }}" data-gal-dot="{{ $i }}">
                                <span class="sr-only">{{ $b['label'] }}</span>
                            </button>
                        @endforeach
                    </div>
                    <button type="button" class="arrow arrow--line" data-gal-prev aria-label="Ảnh trước">‹</button>
                    <button type="button" class="arrow arrow--line" data-gal-next aria-label="Ảnh sau">›</button>
                </div>
            @endif
        </div>
    </section>
@endif
