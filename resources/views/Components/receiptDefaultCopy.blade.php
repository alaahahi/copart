@php
    $cfg = is_array($config ?? null) ? $config : (isset($config) ? $config->toArray() : []);
    $isReceipt = ($voucherKind ?? 'receipt') === 'receipt';
    $brandName = \App\Support\Branding::resolveName((string) ($cfg['first_title_ar'] ?? ''));
    $subtitle = trim((string) ($cfg['second_title_ar'] ?? ''));
    if (in_array($subtitle, ['', 'Laravel'], true)) {
        $subtitle = '';
    }

    $footer = \App\Support\VoucherPrint::footerContact($cfg);
    $phone = $footer['phone'];
    $address = $footer['address'];
    $website = $footer['website'];

    $clientName = $clientData['client']->name ?? '—';
    $currency = $currency ?? '$';
    $amountNum = (float) ($amount ?? 0);
    $amountText = \App\Helpers\Help::formatMoney($amountNum, $currency);
    $amountWords = \App\Helpers\Help::numberToWords($amountNum, $currency);
    $createdDisplay = ! empty($created)
        ? \Carbon\Carbon::parse($created)->timezone((string) config('app.timezone'))->format('d-m-Y H:i')
        : '—';

    $titleAr = $isReceipt ? 'وصل قبض' : 'وصل صرف';
    $titleKu = $isReceipt ? 'وەسڵی وەرگرتن' : 'وەسڵی دراودان';
    $titleEn = $isReceipt ? 'Receipt Voucher' : 'Payment Voucher';
    $partyAr = $isReceipt ? 'استلمت من' : 'دفعت إلى';
    $partyKu = $isReceipt ? 'لە کێ' : 'بـ کێ';
    $partyEn = $isReceipt ? 'Received from' : 'Paid to';
    $currencyMark = in_array($currency, ['IQD', 'iqd'], true) ? 'د.ع' : '$';
    $copyLabel = $copyLabel ?? 'الأصل';
@endphp
<section class="rv-sheet">
    <header class="rv-head">
        <div class="rv-logos">
            <div class="rv-logo-copart">copart</div>
            <div class="rv-logo-manheim">MANHEIM</div>
            <div class="rv-logo-aa">AA</div>
        </div>
        <div class="rv-title">
            <div class="rv-title-ar">{{ $titleAr }}</div>
            <div class="rv-title-en">{{ $titleKu }} · {{ $titleEn }}</div>
        </div>
        <div class="rv-brand">
            <div class="rv-brand-name">{{ $brandName }}</div>
            @if($subtitle !== '')
                <div class="rv-brand-sub">{{ $subtitle }}</div>
            @endif
        </div>
        <span class="rv-copy-label">{{ $copyLabel }}</span>
    </header>

    <div class="rv-meta">
        <div class="rv-meta-left">
            <div class="rv-amount-pill">
                <strong>{{ $amountText }}</strong>
                <span>{{ $currencyMark }}</span>
            </div>
            <span class="rv-meta-type">{{ $titleAr }} · {{ $titleKu }} · {{ $titleEn }}</span>
        </div>
        <div class="rv-meta-right">
            <div class="rv-meta-item">
                <span>الرقم · No.</span>
                <div class="rv-pill">{{ $transactions_id ?? '—' }}</div>
            </div>
            <div class="rv-meta-item">
                <span>بەروار · التاريخ · Date</span>
                <div class="rv-pill" dir="ltr">{{ $createdDisplay }}</div>
            </div>
        </div>
    </div>

    <div class="rv-fields">
        <div class="rv-row">
            <div class="rv-field" style="flex: none; width: 150px;">
                <div class="rv-label">شركة · کۆمپانیا · Company</div>
                <div class="rv-value">{{ $clientName }}</div>
            </div>
            <div class="rv-field">
                <div class="rv-label">{{ $partyAr }} · {{ $partyKu }} · {{ $partyEn }}</div>
                <div class="rv-value">{{ $clientName }}</div>
            </div>
        </div>

        @if(!empty($isCarPayment))
        <div class="rv-row">
            <div class="rv-field" style="flex: none; width: 150px;">
                <div class="rv-label">المركبة · ئۆتۆمبێل · LOT</div>
                <div class="rv-value" dir="ltr" style="text-align: left;">{{ $lotNumber ?? '' }}</div>
            </div>
            <div class="rv-field">
                <div class="rv-label">الباقي · ماوە · Rest</div>
                <div class="rv-value">{{ $restAmount ?? '0' }} {{ $currencyMark }}</div>
            </div>
        </div>
        @endif

        <div class="rv-row">
            <div class="rv-field">
                <div class="rv-label">مبلغ قدره · بڕی پارەکە · In words</div>
                <div class="rv-value" dir="rtl"><bdi>{{ $amountWords }}</bdi></div>
            </div>
        </div>

        <div class="rv-row">
            <div class="rv-field">
                <div class="rv-label">الملاحظات · تێبینی · Notes</div>
                <div class="rv-value">
                    {{ $description ?: '—' }}
                    @if(!empty($isCarPayment) && filled($lotNumber ?? null))
                        <span class="rv-chip">LOT: {{ $lotNumber }}</span>
                    @endif
                    @if(!empty($isCarPayment) && filled($restAmount ?? null))
                        <span class="rv-chip">متبقي: {{ $restAmount }} {{ $currencyMark }}</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="rv-sign-row">
        <div class="rv-sign">
            <div class="rv-sign-hint">دراوه لهلایهت</div>
            <div class="rv-sign-line">المستلم · وەرگر · Receiver</div>
        </div>
    </div>

    @if($address !== '' || $phone !== '' || $website !== '')
    <footer class="rv-foot">
        <div class="rv-foot-phone">
            @if($phone !== '')
                <span>✆</span><span>{{ $phone }}</span>
            @endif
        </div>
        <div class="rv-foot-address">
            @if($website !== ''){{ $website }}@endif
            @if($address !== ''){{ $address }}@endif
        </div>
    </footer>
    @endif
</section>
