{{--
    Màu & ảnh thực tế — MỘT khối có tab thay cho nhiều bộ ảnh rời.

    Tab "Màu xe" là bộ chọn màu (khi xe có màu); các tab còn lại đến từ các
    mục ảnh do người nhập đặt, gộp theo từ khoá tiêu đề (ProductPage::groups,
    config catalog.frontend.product_page.library_groups). Ảnh trùng bị bỏ.

    Link cũ trỏ vào mục ảnh (#ngoai-that, #noi-that, #thu-vien…) vẫn chạy:
    mỗi tab giữ id của các mục gốc, frontend.js mở đúng tab khi URL có #.

    Tắt JS: mọi tab hiện liền nhau, không có nút chết.

    Biến: $product · $library (nhóm ảnh) · $showColors · $colorsInLibrary
--}}
@php
    $tabs = collect();
    // Màu xe đã lên màn đầu (ngay dưới ảnh xe). Chỉ khi màn đầu không có ảnh
    // để đổi (hero video / thiếu ảnh) mới dựng lại bộ chọn màu ở đây.
    if ($showColors && $colorsInLibrary) {
        $tabs->push(['key' => 'mau-xe', 'label' => 'Màu xe', 'anchors' => [], 'colors' => true]);
    }
    foreach ($library as $key => $g) {
        $tabs->push(['key' => 'anh-'.$key, 'label' => $g['label'], 'anchors' => array_values(array_unique($g['anchors'])), 'items' => $g['items']]);
    }
    $withTabs = $tabs->count() > 1;
@endphp

<div class="library" @if ($withTabs) data-tabs data-library @endif>
    @if ($withTabs)
        <div class="library__nav" role="tablist" aria-label="Nhóm ảnh">
            @foreach ($tabs as $i => $tab)
                <button type="button" class="library__tab {{ $i === 0 ? 'is-on' : '' }}" role="tab"
                        id="tab-{{ $tab['key'] }}" aria-controls="panel-{{ $tab['key'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" data-tab="{{ $i }}">
                    {{ $tab['label'] }}
                    @isset($tab['items'])<small>{{ $tab['items']->count() }}</small>@endisset
                </button>
            @endforeach
        </div>
    @endif

    @foreach ($tabs as $i => $tab)
        <div class="library__panel {{ $i === 0 ? 'is-on' : '' }}"
             @if ($withTabs) role="tabpanel" id="panel-{{ $tab['key'] }}" aria-labelledby="tab-{{ $tab['key'] }}" data-tab-panel @endif
             @if (! empty($tab['colors'])) data-library-colors @endif>
            {{-- Neo của các mục ảnh gốc, giữ cho link cũ. --}}
            @foreach ($tab['anchors'] as $anchor)
                <span class="library__anchor" id="{{ $anchor }}"></span>
            @endforeach

            @if (! $withTabs)
                <h3 class="library__solo">{{ $tab['label'] }}</h3>
            @endif

            @if (! empty($tab['colors']))
                @include('frontend.partials.options', ['options' => $product->options, 'product' => $product])
            @else
                <ul class="library__grid">
                    @foreach ($tab['items'] as $item)
                        @php $src = catalog_image($item['image'] ?? null); @endphp
                        <li>
                            <figure>
                                <a href="{{ $src }}" target="_blank" rel="noopener">
                                    <x-img :src="$src" :alt="$item['label'] ?? $product->name.' — '.$tab['label']"
                                           sizes="(max-width: 680px) 50vw, (max-width: 1360px) 33vw, 440px" />
                                </a>
                                @if (filled($item['label'] ?? null) || filled($item['desc'] ?? null))
                                    <figcaption>
                                        @if (filled($item['label'] ?? null))<b>{{ $item['label'] }}</b>@endif
                                        @if (filled($item['desc'] ?? null))<span>{{ $item['desc'] }}</span>@endif
                                    </figcaption>
                                @endif
                            </figure>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
</div>
