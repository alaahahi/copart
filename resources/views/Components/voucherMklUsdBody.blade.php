@php
    $isReceipt = ($voucherType ?? 'receipt') === 'receipt';
    $clientName = $clientName ?? ($clientData['client']->name ?? '');
    $amountDisplay = isset($amount) ? \App\Helpers\Help::formatMoney($amount, $currency ?? '$') : '';
    $amountWords = \App\Helpers\Help::numberToWords((float) ($amount ?? 0), $currency ?? '$');
    $paidUpNum = is_numeric($paidUp ?? null) ? (float) $paidUp : null;
    $restNum = is_numeric($rest ?? null) ? (float) $rest : null;
    $paidUpDisplay = $paidUpNum !== null ? \App\Helpers\Help::formatMoney($paidUpNum, $currency ?? '$') : ($paidUp ?? '');
    $restDisplay = $restNum !== null ? \App\Helpers\Help::formatMoney($restNum, $currency ?? '$') : ($rest ?? '');
    $paidUpWords = $paidUpNum !== null ? \App\Helpers\Help::numberToWords($paidUpNum, $currency ?? '$') : '';
    $restWords = $restNum !== null ? \App\Helpers\Help::numberToWords($restNum, $currency ?? '$') : '';
    $dateParts = [];
    if (!empty($created)) {
        $dt = \Carbon\Carbon::parse($created);
        $dateParts = [$dt->format('Y'), $dt->format('m'), $dt->format('d')];
    }
    $cfg = [];
    if ($config instanceof \Illuminate\Database\Eloquent\Model) {
        $cfg = $config->toArray();
    } elseif (is_array($config ?? null)) {
        $cfg = $config;
    }
    $footer = \App\Support\VoucherPrint::footerContact($cfg);
    $phone = $footer['phone'];
    $address = $footer['address'];
    $website = $footer['website'];
    $logoLeft1 = \App\Helpers\Help::publicAssetUrl($cfg['receipt_logo_left_1'] ?? null);
    $logoLeft2 = \App\Helpers\Help::publicAssetUrl($cfg['receipt_logo_left_2'] ?? null);
    $logoLeft3 = \App\Helpers\Help::publicAssetUrl($cfg['receipt_logo_left_3'] ?? null);
    $logoHaulf = \App\Helpers\Help::publicAssetUrl($cfg['receipt_logo_haulf'] ?? null);
    $logoMain = \App\Helpers\Help::publicAssetUrl($cfg['receipt_logo_main'] ?? null);
    $productName = \App\Support\Branding::name();

    if ($isReceipt) {
        $typeKr = 'فاتوورەی پارە وەرگرتن';
        $typeAr = 'وصل';
        $typeEn = 'Receipt Voucher';
        $partyKr = 'وەرگیرا لە';
        $partyAr = 'استلمت من';
        $partyEn = 'Received from:';
    } else {
        $typeKr = 'فاتوورەی پارەدان';
        $typeAr = 'وصل';
        $typeEn = 'Payment Voucher';
        $partyKr = 'دراوە';
        $partyAr = 'دفعت الى';
        $partyEn = 'Paid to:';
    }
@endphp
<div class="mkl-voucher-sheet">

    {{-- Header --}}
    <div class="mkl-header">
        <div class="mkl-logos-left">
            @if($logoLeft1)
                <img src="{{ $logoLeft1 }}" alt="" class="mkl-partner-logo">
            @endif
            @if($logoLeft2)
                <img src="{{ $logoLeft2 }}" alt="" class="mkl-partner-logo mkl-logo-m">
            @endif
            @if($logoLeft3)
                <img src="{{ $logoLeft3 }}" alt="" class="mkl-partner-logo">
            @endif
        </div>
        <div class="mkl-title">
            <div class="mkl-title-ar">{{ $typeAr }}</div>
            <div class="mkl-title-en">{{ $typeKr }} · {{ $typeEn }}</div>
        </div>
        <div class="mkl-logos-right">
            @if($logoHaulf)
                <img src="{{ $logoHaulf }}" alt="{{ $productName }}" class="mkl-haulf-img">
            @else
                <div>
                    <div class="mkl-haulf">{{ $productName }}</div>
                </div>
            @endif
            @if($logoMain)
                <img src="{{ $logoMain }}" alt="Logo" class="mkl-main-logo">
            @endif
        </div>
    </div>

    {{-- Amount + Type bar --}}
    <div class="mkl-type-bar">
        <div class="mkl-type-options">
            <div class="mkl-type-item">
                <span class="mkl-check checked"></span>
                <span>{{ $typeAr }} · {{ $typeKr }} · {{ $typeEn }}</span>
            </div>
        </div>
        <div class="mkl-currency-box">
            <div class="mkl-amount-cell" dir="ltr">{{ $amountDisplay }}</div>
            <div class="mkl-currency-label">{{ $currency ?? '$' }}</div>
        </div>
    </div>

    {{-- Date row --}}
    <div class="mkl-date-row" style="direction: ltr;">
        <span class="mkl-date-label">بەروار · التاريخ · Date :</span>
        <span class="mkl-date-value">
            {{ $dateParts[0] ?? '202' }} / {{ $dateParts[1] ?? '' }} / {{ $dateParts[2] ?? '' }}
        </span>
    </div>

    {{-- Fields --}}
    <div class="mkl-fields-wrap">
        <div class="mkl-field-row">
            <span class="mkl-field-ar">
                <span class="mkl-kr">{{ $partyKr }}</span>
                <span>{{ $partyAr }}</span>
            </span>
            <span class="mkl-field-value">{{ $clientName }}</span>
            <span class="mkl-field-en">{{ $partyEn }}</span>
        </div>

        <div class="mkl-field-row">
            <span class="mkl-field-ar">
                <span class="mkl-kr">بڕی پارە</span>
                <span>المبلغ</span>
            </span>
            <span class="mkl-field-value mkl-amount-words">
                <bdi dir="ltr">{{ $amountDisplay }} {{ $currency ?? '$' }}</bdi>
                <strong>({{ $amountWords }})</strong>
            </span>
            <span class="mkl-field-en">Amount:</span>
        </div>

        @if(!empty($description))
        <div class="mkl-field-row">
            <span class="mkl-field-ar">
                <span class="mkl-kr">تێبینی</span>
                <span>ملاحظات</span>
            </span>
            <span class="mkl-field-value mkl-amount-words">{{ $description }}</span>
            <span class="mkl-field-en">Notes:</span>
        </div>
        @endif

        @if($isCarPayment ?? false)
        <div class="mkl-car-section-label">
            <span>دفع على حساب السيارة</span>
        </div>
        <div class="mkl-field-row">
            <span class="mkl-field-ar">
                <span class="mkl-kr">ژمارەی لۆت</span>
                <span>رقم اللوت</span>
            </span>
            <span class="mkl-field-value" dir="ltr">{{ $lot ?? '' }}</span>
            <span class="mkl-field-en">LOT:</span>
        </div>
        <div class="mkl-field-row">
            <span class="mkl-field-ar">
                <span class="mkl-kr">ژمارەی شاسی</span>
                <span>رقم الشاصي</span>
            </span>
            <span class="mkl-field-value" dir="ltr">{{ $vin ?? '' }}</span>
            <span class="mkl-field-en">VIN:</span>
        </div>

        <div class="mkl-dual-row">
            <div class="mkl-dual-group">
                <span class="mkl-field-ar">
                    <span class="mkl-kr">وەرگیراو</span>
                    <span>المدفوع</span>
                </span>
                <span class="mkl-field-value mkl-amount-words">
                    @if($paidUpWords !== '')
                        <bdi dir="ltr">{{ $paidUpDisplay }} {{ $currency ?? '$' }}</bdi>
                        <strong>({{ $paidUpWords }})</strong>
                    @else
                        {{ $paidUp ?? '' }}
                    @endif
                </span>
                <span class="mkl-field-en">Paid up:</span>
            </div>
            <div class="mkl-dual-group">
                <span class="mkl-field-ar">
                    <span class="mkl-kr">ماوە</span>
                    <span>الباقي</span>
                </span>
                <span class="mkl-field-value mkl-amount-words">
                    @if($restWords !== '')
                        <bdi dir="ltr">{{ $restDisplay }} {{ $currency ?? '$' }}</bdi>
                        <strong>({{ $restWords }})</strong>
                    @else
                        {{ $rest ?? '' }}
                    @endif
                </span>
                <span class="mkl-field-en">Rest:</span>
            </div>
        </div>
        @endif
    </div>

    {{-- Signature: المستلم only --}}
    <div class="mkl-signatures">
        <div class="mkl-sign-box">
            <span class="mkl-sign-hint">دراوه لهلایهت</span>
            المستلم · وەرگر · Receiver
        </div>
    </div>

    {{-- Footer --}}
    <div class="mkl-footer">
        <div class="mkl-footer-phone">
            @if($phone !== '')
                <span>✆</span><span dir="ltr">{{ $phone }}</span>
            @endif
        </div>
        <div class="mkl-footer-address">
            @if($website !== ''){{ $website }}@endif
            @if($address !== ''){{ $address }}@endif
        </div>
    </div>

</div>
