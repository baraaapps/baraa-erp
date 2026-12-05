@extends('layouts.pos')

@section('title', 'نقاط البيع')

@section('content')
@if($promotions->isNotEmpty())
    <div class="alert alert-info promo-banner">
        🎉 <strong>عروض ترويجية سارية الآن:</strong>
        @foreach($promotions as $promo)
            <span class="badge badge-turq">{{ $promo->name }} — خصم {{ number_format($promo->percent, 2) }}% {{ $promo->product ? 'على '.$promo->product->name : 'على كل المنتجات' }}</span>
        @endforeach
    </div>
@endif
<div class="grid-kpi">
    <div class="kpi turq">
        <div class="kpi-label">مبيعات اليوم ({{ $summary['date'] }})</div>
        <div class="kpi-value">{{ $summary['count'] }} <small>عملية</small></div>
        <div class="kpi-note">إجمالي اليوم</div>
    </div>
    <div class="kpi green">
        <div class="kpi-label">إجمالي مبيعات اليوم</div>
        <div class="kpi-value">{{ number_format($summary['total'], 2) }} <small>ر.س</small></div>
        <div class="kpi-note">شامل ضريبة 15%</div>
    </div>
    <div class="kpi">
        <div class="kpi-label">نقدي 💵</div>
        <div class="kpi-value">{{ number_format($summary['cash_total'], 2) }} <small>ر.س</small></div>
        <div class="kpi-note">{{ $summary['cash_count'] }} عملية نقدية</div>
    </div>
    <div class="kpi amber">
        <div class="kpi-label">بطاقة 💳</div>
        <div class="kpi-value">{{ number_format($summary['card_total'], 2) }} <small>ر.س</small></div>
        <div class="kpi-note">{{ $summary['card_count'] }} عملية بطاقة</div>
    </div>
</div>

<form method="POST" action="{{ route('pos.complete') }}" id="posForm">
    @csrf
    <div class="pos-grid">
        {{-- المنتجات والبحث --}}
        <section class="card pos-products">
            <div class="card-head">
                <div>
                    <h2>المنتجات</h2>
                    <p class="sub">ابحث بالاسم أو SKU أو الباركود، أو اضغط على المنتج لإضافته للسلة.</p>
                </div>
            </div>
            <div class="pos-search">
                <input type="text" id="posSearch" class="form-control" placeholder="🔍 ابحث… أو امسح الباركود ثم Enter" autocomplete="off">
            </div>
            <div class="pos-product-grid" id="productGrid">
                @foreach($products as $product)
                    <button type="button" class="pos-product" data-id="{{ $product->id }}"
                            data-name="{{ $product->name }}" data-sku="{{ $product->sku }}"
                            data-barcode="{{ $product->barcode ?? '' }}" data-price="{{ $product->sale_price }}"
                            data-vat="{{ $product->vat_rate }}" data-stock="{{ $product->available_stock }}">
                        <span class="pos-product-name">{{ $product->name }}</span>
                        <span class="pos-product-price">{{ number_format($product->sale_price, 2) }} ر.س</span>
                        <span class="pos-product-meta">
                            {{ $product->sku }}
                            @if($product->barcode) • <span dir="ltr">{{ $product->barcode }}</span> @endif
                        </span>
                        <span class="pos-product-stock {{ $product->available_stock <= 0 ? 'out' : '' }}">
                            المتاح: {{ $product->available_stock }}
                        </span>
                    </button>
                @endforeach
            </div>
            <p class="sub" id="noResults" style="display:none">لا توجد منتجات مطابقة للبحث.</p>
        </section>

        {{-- السلة والدفع --}}
        <section class="card pos-cart">
            <div class="card-head">
                <div>
                    <h2>🧾 السلة</h2>
                    <p class="sub">العميل الافتراضي: عميل نقدي.</p>
                </div>
            </div>

            <label class="form-label">العميل (اختياري)</label>
            <select name="customer_id" id="customerSelect" class="form-control">
                <option value="">عميل نقدي (بدون اسم)</option>
                @foreach($customers as $customer)
                    <option value="{{ $customer->id }}">{{ $customer->name }}{{ $customer->priceList ? ' — '.$customer->priceList->name : '' }}</option>
                @endforeach
            </select>

            <div class="table-wrap" style="margin-top:14px">
                <table class="table" id="cartTable">
                    <thead>
                        <tr><th>المنتج</th><th>الكمية</th><th>السعر</th><th>الإجمالي</th><th></th></tr>
                    </thead>
                    <tbody id="cartBody">
                        <tr id="cartEmpty"><td colspan="5" class="empty">السلة فارغة — أضف منتجات من القائمة.</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="pos-totals">
                <div class="pos-total-row"><span>الصافي قبل الخصم</span><strong id="grossVal">0.00 ر.س</strong></div>
                <div class="pos-total-row" id="discountRow" style="display:none"><span>إجمالي الخصم</span><strong id="discountVal">0.00 ر.س</strong></div>
                <div class="pos-total-row"><span>الصافي بعد الخصم (قبل الضريبة)</span><strong id="subtotalVal">0.00 ر.س</strong></div>
                <div class="pos-total-row"><span>ضريبة القيمة المضافة (15%)</span><strong id="vatVal">0.00 ر.س</strong></div>
                <div class="pos-total-row grand"><span>الإجمالي المستحق</span><strong id="totalVal">0.00 ر.س</strong></div>
            </div>

            <label class="form-label">طريقة الدفع</label>
            <div class="pos-methods">
                <label class="pos-method"><input type="radio" name="method" value="cash" checked> 💵 نقدي</label>
                <label class="pos-method"><input type="radio" name="method" value="card"> 💳 بطاقة (مدى)</label>
            </div>

            <div id="cashBox">
                <label class="form-label">المبلغ المستلم (ر.س)</label>
                <input type="number" name="tendered" id="tenderedInput" class="form-control" min="0" step="0.01" placeholder="0.00">
                <div class="pos-total-row grand" style="margin-top:10px"><span>الباقي للعميل</span><strong id="changeVal">0.00 ر.س</strong></div>
            </div>

            <div id="cartInputs"></div>
            <button type="submit" class="btn btn-primary pos-complete" id="completeBtn" disabled>✅ إتمام البيع وطباعة الإيصال</button>
        </section>
    </div>
</form>

<script>
(function () {
    var cart = {}; // id -> {id, name, price, vat, stock, qty}
    var products = {};
    document.querySelectorAll('.pos-product').forEach(function (el) {
        products[el.dataset.id] = {
            id: el.dataset.id, name: el.dataset.name,
            price: parseFloat(el.dataset.price), vat: parseFloat(el.dataset.vat),
            stock: parseInt(el.dataset.stock, 10)
        };
        el.addEventListener('click', function () { addToCart(el.dataset.id); });
    });

    var searchInput = document.getElementById('posSearch');
    var grid = document.getElementById('productGrid');
    var noResults = document.getElementById('noResults');

    // (v1.7) تسعير العميل: قائمة أسعاره + أفضل خصم منطبق — نفس قاعدة
    // الخادم (خصم واحد فقط: الأعلى نسبةً؛ عند التعادل عرض ثم شريحة ثم خصم ثابت).
    var standardPrices = {};
    Object.keys(products).forEach(function (id) { standardPrices[id] = products[id].price; });
    var pricing = { flat_percent: 0, promotions: [], tiers: [] };
    var pricingUrlTemplate = "{{ route('pricing.customer-prices', ['customer' => '__ID__']) }}";

    function bestDiscount(id, qty) {
        var best = { percent: 0, rank: 9 };
        function consider(percent, rank) {
            if (percent > best.percent || (percent === best.percent && rank < best.rank)) {
                best = { percent: percent, rank: rank };
            }
        }
        if (pricing.flat_percent > 0) consider(pricing.flat_percent, 2);
        pricing.promotions.forEach(function (p) {
            if (p.product_id === null || String(p.product_id) === String(id)) consider(p.percent, 0);
        });
        pricing.tiers.forEach(function (t) {
            if (qty >= t.min_quantity && (t.product_id === null || String(t.product_id) === String(id))) consider(t.percent, 1);
        });
        return best.percent;
    }

    function refreshGridPrices() {
        document.querySelectorAll('.pos-product').forEach(function (el) {
            el.dataset.price = products[el.dataset.id].price;
            var span = el.querySelector('.pos-product-price');
            if (span) span.textContent = products[el.dataset.id].price.toFixed(2) + ' ر.س';
        });
    }

    function applyCustomerPricing(data) {
        var map = data.prices || {};
        Object.keys(products).forEach(function (id) {
            if (map[id] !== undefined) products[id].price = parseFloat(map[id]);
        });
        pricing = { flat_percent: data.flat_percent || 0, promotions: data.promotions || [], tiers: data.tiers || [] };
        refreshGridPrices();
        render();
    }

    function resetCustomerPricing() {
        Object.keys(products).forEach(function (id) { products[id].price = standardPrices[id]; });
        pricing = { flat_percent: 0, promotions: [], tiers: [] };
        refreshGridPrices();
        render();
    }

    document.getElementById('customerSelect').addEventListener('change', function (e) {
        var id = e.target.value;
        if (!id) { resetCustomerPricing(); return; }
        fetch(pricingUrlTemplate.replace('__ID__', id))
            .then(function (r) { return r.json(); })
            .then(applyCustomerPricing)
            .catch(function () { /* يبقى السعر القياسي عند فشل الجلب */ });
    });

    function norm(s) { return (s || '').toString().trim().toLowerCase(); }

    searchInput.addEventListener('input', function () {
        var q = norm(searchInput.value);
        var visible = 0;
        document.querySelectorAll('.pos-product').forEach(function (el) {
            var hay = norm(el.dataset.name + ' ' + el.dataset.sku + ' ' + el.dataset.barcode);
            var show = !q || hay.indexOf(q) !== -1;
            el.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        noResults.style.display = visible === 0 ? '' : 'none';
    });

    // Enter يضيف أول منتج ظاهر (يناسب قارئ الباركود).
    searchInput.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        var first = document.querySelector('.pos-product:not([style*="none"])');
        if (first) { addToCart(first.dataset.id); searchInput.value = ''; searchInput.dispatchEvent(new Event('input')); }
    });

    function addToCart(id) {
        var p = products[id];
        if (!p) return;
        var current = cart[id] ? cart[id].qty : 0;
        if (current + 1 > p.stock) {
            alert('الكمية المتاحة من «' + p.name + '» هي ' + p.stock + ' فقط.');
            return;
        }
        if (!cart[id]) cart[id] = { id: p.id, name: p.name, price: p.price, vat: p.vat, stock: p.stock, qty: 0 };
        cart[id].qty++;
        render();
    }

    function changeQty(id, delta) {
        if (!cart[id]) return;
        var next = cart[id].qty + delta;
        if (next > cart[id].stock) { alert('الكمية المتاحة من «' + cart[id].name + '» هي ' + cart[id].stock + ' فقط.'); return; }
        if (next <= 0) { delete cart[id]; } else { cart[id].qty = next; }
        render();
    }

    function removeLine(id) { delete cart[id]; render(); }

    function money(n) { return n.toFixed(2) + ' ر.س'; }

    function render() {
        var body = document.getElementById('cartBody');
        var inputs = document.getElementById('cartInputs');
        var subtotal = 0, vat = 0, gross = 0, discount = 0, idx = 0;
        body.innerHTML = '';
        inputs.innerHTML = '';
        var ids = Object.keys(cart);
        if (ids.length === 0) {
            body.innerHTML = '<tr><td colspan="5" class="empty">السلة فارغة — أضف منتجات من القائمة.</td></tr>';
        }
        ids.forEach(function (id) {
            var item = cart[id];
            var lineGross = Math.round(item.qty * item.price * 100) / 100;
            var discAmt = Math.round(lineGross * bestDiscount(id, item.qty)) / 100;
            var net = Math.round((lineGross - discAmt) * 100) / 100;
            var lineVat = Math.round(net * item.vat / 100 * 100) / 100;
            gross += lineGross; discount += discAmt; subtotal += net; vat += lineVat;
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td>' + item.name + '</td>' +
                '<td class="num"><button type="button" class="btn btn-sm btn-outline" data-act="dec" data-id="' + id + '">−</button> ' +
                item.qty + ' <button type="button" class="btn btn-sm btn-outline" data-act="inc" data-id="' + id + '">+</button></td>' +
                '<td class="num">' + money(item.price) + '</td>' +
                '<td class="num">' + money(net + lineVat) + '</td>' +
                '<td><button type="button" class="btn btn-sm btn-outline" data-act="del" data-id="' + id + '">✕</button></td>';
            body.appendChild(tr);
            inputs.innerHTML += '<input type="hidden" name="lines[' + idx + '][product_id]" value="' + id + '">' +
                '<input type="hidden" name="lines[' + idx + '][quantity]" value="' + item.qty + '">';
            idx++;
        });
        body.querySelectorAll('button[data-act]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var act = btn.dataset.act, id = btn.dataset.id;
                if (act === 'inc') changeQty(id, 1);
                else if (act === 'dec') changeQty(id, -1);
                else removeLine(id);
            });
        });
        subtotal = Math.round(subtotal * 100) / 100;
        vat = Math.round(vat * 100) / 100;
        gross = Math.round(gross * 100) / 100;
        discount = Math.round(discount * 100) / 100;
        var total = Math.round((subtotal + vat) * 100) / 100;
        document.getElementById('grossVal').textContent = money(gross);
        document.getElementById('discountRow').style.display = discount > 0 ? '' : 'none';
        document.getElementById('discountVal').textContent = '− ' + money(discount);
        document.getElementById('subtotalVal').textContent = money(subtotal);
        document.getElementById('vatVal').textContent = money(vat);
        document.getElementById('totalVal').textContent = money(total);
        document.getElementById('completeBtn').disabled = ids.length === 0;
        updateChange();
    }

    function method() {
        return document.querySelector('input[name="method"]:checked').value;
    }

    function updateChange() {
        var total = parseFloat(document.getElementById('totalVal').textContent) || 0;
        var tendered = parseFloat(document.getElementById('tenderedInput').value) || 0;
        var change = Math.round((tendered - total) * 100) / 100;
        document.getElementById('changeVal').textContent = money(Math.max(change, 0));
    }

    document.querySelectorAll('input[name="method"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.getElementById('cashBox').style.display = method() === 'cash' ? '' : 'none';
            updateChange();
        });
    });
    document.getElementById('tenderedInput').addEventListener('input', updateChange);

    document.getElementById('posForm').addEventListener('submit', function (e) {
        if (Object.keys(cart).length === 0) { e.preventDefault(); return; }
        if (method() === 'cash') {
            var total = parseFloat(document.getElementById('totalVal').textContent) || 0;
            var tendered = parseFloat(document.getElementById('tenderedInput').value) || 0;
            if (tendered < total) {
                e.preventDefault();
                alert('المبلغ المستلم (' + tendered.toFixed(2) + ' ر.س) أقل من الإجمالي (' + total.toFixed(2) + ' ر.س).');
            }
        }
    });

    render();
})();
</script>
@endsection
