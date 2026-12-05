{{-- سطور البنود المشتركة بين نموذجي عرض السعر والفاتورة --}}
{{-- المتغيرات: $products (مجموعة المنتجات أو فارغة)، $prefillLines (اختياري: سطور جاهزة)، $showDiscount (اختياري: عمود خصم يدوي — الفواتير فقط) --}}
@php
    $rows = $prefillLines ?? [null, null, null];
    $rowIndex = 0;
    $showDiscount = $showDiscount ?? false;
@endphp
<div class="card">
    <div class="card-head"><h2>البنود</h2><button type="button" class="btn btn-sm btn-outline" id="add-line-btn">+ إضافة بند</button></div>
    <div class="table-wrap">
        <table class="table" id="lines-table">
            <thead>
                <tr>
                    <th>البيان</th>
                    <th style="width:200px">المنتج (اختياري)</th>
                    <th style="width:90px">الكمية</th>
                    <th style="width:130px">سعر الوحدة (ر.س)</th>
                    @if($showDiscount)<th style="width:80px">الخصم %</th>@endif
                    <th style="width:90px">الضريبة %</th>
                </tr>
            </thead>
            <tbody id="lines-body">
                @foreach($rows as $row)
                    <tr class="line-row">
                        <td><input type="text" name="lines[{{ $rowIndex }}][description]" class="form-control" value="{{ old('lines.'.$rowIndex.'.description', $row['description'] ?? '') }}" placeholder="مثال: لابتوب HP 250"></td>
                        <td>
                            <select name="lines[{{ $rowIndex }}][product_id]" class="form-control">
                                <option value="">— بدون منتج —</option>
                                @foreach($products as $product)
                                    <option value="{{ $product->id }}" {{ (int) old('lines.'.$rowIndex.'.product_id', $row['product_id'] ?? 0) === (int) $product->id ? 'selected' : '' }}>
                                        {{ $product->name }} — {{ number_format($product->sale_price, 2) }} ر.س
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="number" name="lines[{{ $rowIndex }}][quantity]" class="form-control" min="1" value="{{ old('lines.'.$rowIndex.'.quantity', $row['quantity'] ?? 1) }}"></td>
                        <td><input type="number" step="0.01" min="0" name="lines[{{ $rowIndex }}][unit_price]" class="form-control" value="{{ old('lines.'.$rowIndex.'.unit_price', $row['unit_price'] ?? '') }}"></td>
                        @if($showDiscount)
                            <td><input type="number" step="0.01" min="0" max="100" name="lines[{{ $rowIndex }}][discount_percent]" class="form-control" value="{{ old('lines.'.$rowIndex.'.discount_percent', $row['discount_percent'] ?? '') }}" placeholder="0"></td>
                        @endif
                        <td><input type="number" step="0.01" min="0" max="100" name="lines[{{ $rowIndex }}][vat_rate]" class="form-control" value="{{ old('lines.'.$rowIndex.'.vat_rate', $row['vat_rate'] ?? 15) }}"></td>
                    </tr>
                    @php $rowIndex++; @endphp
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="hint">تُحسب الضريبة تلقائياً بنسبة 15% من صافي كل بند، وتُهمل السطور الفارغة.
    @if($showDiscount) سعر الوحدة الفارغ يُملأ تلقائيًا من قائمة أسعار العميل عند اختيار المنتج؛ والخصم اليدوي ينافس القواعد التلقائية والعروض — يُطبَّق الأعلى نسبةً فقط. @endif</p>
</div>
<script>
(function () {
    var index = {{ $rowIndex }};
    var body = document.getElementById('lines-body');
    document.getElementById('add-line-btn').addEventListener('click', function () {
        var first = body.querySelector('.line-row');
        var clone = first.cloneNode(true);
        clone.querySelectorAll('input, select').forEach(function (el) {
            el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + index + ']');
            if (el.tagName === 'SELECT') { el.selectedIndex = 0; }
            else if (el.name.indexOf('[quantity]') !== -1) { el.value = 1; }
            else if (el.name.indexOf('[vat_rate]') !== -1) { el.value = 15; }
            else { el.value = ''; }
        });
        body.appendChild(clone);
        index++;
    });
})();

// (v1.7) تعبئة سعر الوحدة من قائمة أسعار العميل عند اختيار المنتج.
(function () {
    var customerSelect = document.getElementById('customer_id');
    var body = document.getElementById('lines-body');
    if (!customerSelect || !body) return;
    var urlTemplate = "{{ route('pricing.customer-prices', ['customer' => '__ID__']) }}";
    var prices = {};

    function fillRow(row) {
        var productSelect = row.querySelector('select[name*="[product_id]"]');
        var priceInput = row.querySelector('input[name*="[unit_price]"]');
        if (!productSelect || !priceInput || !productSelect.value) return;
        if (priceInput.value !== '') return;
        var price = prices[productSelect.value];
        if (price !== undefined) priceInput.value = price;
    }

    function fillAll() { body.querySelectorAll('.line-row').forEach(fillRow); }

    customerSelect.addEventListener('change', function () {
        prices = {};
        if (!customerSelect.value) return;
        fetch(urlTemplate.replace('__ID__', customerSelect.value))
            .then(function (r) { return r.json(); })
            .then(function (data) { prices = data.prices || {}; fillAll(); })
            .catch(function () { /* يبقى السعر القياسي عند فشل الجلب */ });
    });

    body.addEventListener('change', function (e) {
        if (e.target && e.target.name && e.target.name.indexOf('[product_id]') !== -1) {
            fillRow(e.target.closest('.line-row'));
        }
    });

    if (customerSelect.value) customerSelect.dispatchEvent(new Event('change'));
})();
</script>
