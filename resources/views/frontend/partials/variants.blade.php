{{--
    Phiên bản & giá — so sánh theo hàng.

    Nhiều phiên bản: thẻ đứng cạnh nhau, mỗi dòng (giá, chênh lệch, quãng
    đường, pin, khác biệt) thẳng hàng giữa các thẻ nhờ subgrid. Dòng nào mọi
    bản giống nhau thì gom về "Cả N phiên bản" hiện MỘT lần dưới bảng.

    Một phiên bản (hoặc chưa khai phiên bản): không có khung "so sánh", chỉ
    giá, ghi chú và hai nút.

    Nút "Nhận giá lăn bánh" / "Lái thử" ở từng thẻ mang sẵn xe + phiên bản
    sang /dat-coc, trang đó điền phiên bản vào ô ghi chú — khách không phải
    chọn lại.

    Biến: $product · $page · $quoteUrl · $testDriveUrl
--}}
@php
    $t = $page->trims();
    $variants = $t['variants'];
    $multi = $variants->count() > 1;
    $baseName = $multi
        ? optional($variants->filter(fn ($v) => (float) $v->price > 0)->sortBy(fn ($v) => (float) $v->price)->first())->name
        : null;
    $clean = fn ($s) => \App\Support\ProductPage::cleanName((string) $s);
    $link = fn (array $q) => Route::has('booking') ? route('booking', ['xe' => $product->slug] + $q) : null;
@endphp

@if ($variants->isEmpty())
    {{-- Chưa khai phiên bản: chỉ giá từ, đã có ở màn đầu → một dòng gọn. --}}
    <div class="trims trims--single">
        <article class="trim">
            <h3 class="trim__name">{{ $product->name }}</h3>
            <div class="trim__price">
                <span>Giá bán</span>
                <b>{{ $page->priceFrom() ? catalog_money($page->priceFrom()) : 'Liên hệ' }}</b>
                @if ($page->priceListed())
                    <s>Niêm yết {{ catalog_money($page->priceListed()) }}</s>
                @endif
            </div>
            <div class="trim__actions">
                @if ($quoteUrl)<a class="btn btn--accent" href="{{ $quoteUrl }}">{{ catalog_label('cta.quote', 'Nhận giá lăn bánh') }}</a>@endif
                @if ($testDriveUrl)<a class="trim__test" href="{{ $testDriveUrl }}">Đăng ký lái thử</a>@endif
            </div>
        </article>
    </div>
@else
    <div class="trims {{ $multi ? 'trims--compare' : 'trims--single' }}" style="--trim-count: {{ $variants->count() }}">
        @foreach ($variants as $i => $v)
            @php
                $name = $clean($v->name);
                $price = (float) $v->price;
                $listed = (float) $v->price_original;
                $delta = $multi && $price > 0 && $t['base'] ? $price - $t['base'] : null;
                $notes = $t['notes'][$i] ?? [];
            @endphp
            <article class="trim {{ $v->is_default ? 'trim--default' : '' }}">
                <h3 class="trim__name">{{ $name }}</h3>

                <div class="trim__price">
                    <span>Giá bán</span>
                    <b>{{ $price > 0 ? catalog_money($price) : 'Liên hệ' }}</b>
                    @if ($listed > $price && $price > 0)
                        <s>Niêm yết {{ catalog_money($listed) }}</s>
                    @endif
                </div>

                @if ($multi)
                    <p class="trim__delta">
                        @if ($delta === null)
                            &nbsp;
                        @elseif ($delta > 0)
                            +{{ catalog_money_short($delta) }} so với {{ $clean($baseName) }}
                        @else
                            Giá thấp nhất
                        @endif
                    </p>
                @endif

                @if ($t['rows'])
                    <dl class="trim__rows">
                        @foreach ($t['rows'] as $row)
                            <div>
                                <dt>{{ $row['label'] }}</dt>
                                <dd>{{ $row['values'][$i] ?? '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @elseif ($multi)
                    <div class="trim__rows" aria-hidden="true"></div>
                @endif

                @if ($notes)
                    <ul class="trim__notes">
                        @foreach ($notes as $n)<li>{{ $n }}</li>@endforeach
                    </ul>
                @elseif ($multi)
                    <div class="trim__notes" aria-hidden="true"></div>
                @endif

                <div class="trim__actions">
                    @if ($q = $link(['phien-ban' => $name]))
                        <a class="btn btn--accent" href="{{ $q }}">{{ catalog_label('cta.quote', 'Nhận giá lăn bánh') }}<span class="sr-only"> {{ $name }}</span></a>
                        <a class="trim__test" href="{{ $link(['phien-ban' => $name, 'hinh-thuc' => 'dat-lich-lai-thu']) }}">Lái thử {{ $multi ? 'bản này' : $name }}</a>
                    @else
                        <a class="btn btn--accent" href="{{ $quoteUrl }}">{{ catalog_label('cta.quote', 'Nhận giá lăn bánh') }}</a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    @if ($t['shared'])
        <p class="trims__shared">
            <b>{{ $multi ? 'Cả '.$variants->count().' phiên bản' : 'Ghi chú' }}:</b>
            {{ implode(' · ', $t['shared']) }}
        </p>
    @endif
@endif
