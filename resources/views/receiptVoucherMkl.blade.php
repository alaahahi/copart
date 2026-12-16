<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ \App\Support\Branding::name() }} — {{ ($voucherType ?? 'receipt') === 'receipt' ? 'وصل قبض' : 'وصل صرف' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        @page { size: A4 portrait; margin: 6mm; }
        * { box-sizing: border-box; }
        html, body {
            margin: 0; padding: 0;
            font-family: Tahoma, Arial, sans-serif;
            background: #fff; color: #0F172A; direction: rtl;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }

        /* ─── Page layout ─── */
        .mkl-a4-page { width: 100%; min-height: 285mm; display: flex; flex-direction: column; }
        .mkl-voucher-slot { flex: 1 1 0; min-height: 0; display: flex; align-items: stretch; }
        .mkl-cut-line { flex: 0 0 auto; border-top: 1px dashed #94a3b8; margin: 3mm 0; }
        .mkl-voucher-sheet {
            width: 100%; border: 1px solid #CBD5E1; overflow: hidden;
            display: flex; flex-direction: column;
            font-size: 12px; line-height: 1.35; page-break-inside: avoid; direction: rtl;
        }

        /* ─── Header ─── */
        .mkl-header {
            background: #0E2550;
            padding: 10px 16px;
            display: flex; flex-direction: row; align-items: center;
            justify-content: space-between; gap: 10px;
            direction: ltr; unicode-bidi: isolate;
            min-height: 76px;
        }
        .mkl-logos-left { display: flex; align-items: center; gap: 8px; }
        .mkl-partner-logo { height: 38px; max-width: 70px; object-fit: contain; }
        .mkl-logo-m { height: 40px; }
        .mkl-title { text-align: center; flex: 1; }
        .mkl-title-ar { color: white; font-size: 20px; font-weight: 900; line-height: 1.1; }
        .mkl-title-en { color: rgba(255,255,255,.55); font-size: 10px; letter-spacing: 1px; margin-top: 4px; }
        .mkl-logos-right { display: flex; align-items: center; gap: 8px; text-align: right; }
        .mkl-haulf-img { max-width: 72px; max-height: 70px; object-fit: contain; }
        .mkl-haulf { font-size: 18px; font-weight: 900; letter-spacing: .5px; line-height: 1; color: white; }
        .mkl-haulf-sub { font-size: 6.5px; font-weight: 600; color: rgba(255,255,255,.45); letter-spacing: 2px; margin-top: 3px; }
        .mkl-main-logo { height: 52px; max-width: 120px; object-fit: contain; }

        /* ─── Sub-bar: Amount + Date ─── */
        .mkl-type-bar {
            background: white; border-bottom: 1.5px solid #E9EDF3;
            padding: 7px 16px; display: flex; justify-content: space-between;
            align-items: center; gap: 16px;
        }
        .mkl-type-options { display: flex; align-items: center; gap: 10px; }
        .mkl-type-item { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: #1E293B; }
        .mkl-check { width: 14px; height: 14px; border: 2px solid #0E2550; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .mkl-check.checked::after { content: '✓'; font-size: 11px; font-weight: 900; color: #0E2550; }
        .mkl-kr { font-size: 12px; }
        .mkl-ar { font-weight: 800; font-size: 13px; }
        .mkl-en { font-size: 10px; font-style: italic; direction: ltr; unicode-bidi: isolate; }
        .mkl-currency-box {
            background: #0E2550; color: white; border-radius: 6px;
            padding: 4px 14px; display: flex; align-items: baseline;
            gap: 5px; direction: ltr; flex-shrink: 0;
        }
        .mkl-amount-cell { font-size: 15px; font-weight: 800; color: white; direction: ltr; }
        .mkl-currency-label { font-size: 8px; font-weight: 500; color: rgba(255,255,255,.6); }

        /* ─── Date row ─── */
        .mkl-date-row {
            display: flex; align-items: center; gap: 8px;
            padding: 6px 16px; font-size: 11px; font-weight: 600;
            border-bottom: 1px solid #F1F5F9; background: #F8FAFC; direction: rtl;
        }
        .mkl-date-value {
            border: 1.5px solid #0E2550; border-radius: 20px;
            padding: 2px 12px; min-width: 90px; text-align: center;
            font-size: 11px; font-weight: 700; color: #0E2550;
            direction: ltr; unicode-bidi: isolate;
        }
        .mkl-date-label { font-size: 8.5px; color: #94A3B8; }

        /* ─── Fields ─── */
        .mkl-field-row {
            display: grid; grid-template-columns: 110px 1fr 80px;
            align-items: end; gap: 8px; padding: 0 16px; margin-bottom: 7px; font-size: 12px;
        }
        .mkl-split-row { grid-template-columns: 46px 1fr 46px 1fr; direction: ltr; }
        .mkl-dual-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; padding: 0 16px; margin-bottom: 7px; }
        .mkl-dual-group { display: grid; grid-template-columns: 65px 1fr 52px; align-items: end; gap: 6px; }
        .mkl-field-en { font-size: 10px; font-weight: 600; white-space: nowrap; direction: ltr; unicode-bidi: isolate; text-align: left; color: #64748B; }
        .mkl-field-value {
            border-bottom: 1.5px solid #E2E8F0; min-height: 20px;
            padding: 2px 4px 3px; font-weight: 600; font-size: 12px;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: right;
        }
        .mkl-amount-words { white-space: normal; overflow: visible; text-overflow: unset; line-height: 1.4; }
        .mkl-amount-words strong { font-weight: 800; margin-inline-start: 4px; }
        .mkl-field-ar { text-align: right; font-size: 10px; font-weight: 700; line-height: 1.3; color: #334155; }
        .mkl-fields-wrap { padding-top: 8px; }

        /* ─── Signature ─── */
        .mkl-signatures {
            display: flex; justify-content: flex-end;
            padding: 8px 16px; border-top: 1.5px solid #E9EDF3; margin-top: auto;
        }
        .mkl-sign-box {
            width: 160px; text-align: center;
            border-top: 1.5px solid #CBD5E1; padding-top: 20px;
            font-size: 11px; font-weight: 700; color: #334155;
        }
        .mkl-sign-hint { font-size: 7px; color: #CBD5E1; margin-bottom: 18px; display: block; border-top: none; padding-top: 0; }

        /* ─── Footer ─── */
        .mkl-footer {
            background: #0E2550; padding: 7px 16px;
            display: flex; justify-content: space-between; align-items: center;
            gap: 8px; margin-top: auto; direction: ltr;
        }
        .mkl-footer-phone { color: rgba(255,255,255,.65); font-size: 11px; display: flex; align-items: center; gap: 5px; }
        .mkl-footer-address { color: #93C5FD; font-size: 11px; font-weight: 600; letter-spacing: .5px; }

        /* ─── Car section label ─── */
        .mkl-car-section-label {
            display: flex; align-items: center; gap: 6px;
            margin: 4px 16px 6px; padding: 4px 10px;
            background: #EEF2FF; border-right: 3px solid #0E2550;
            border-radius: 2px; font-size: 10px; font-weight: 700; color: #1E3A8A;
        }
        .mkl-car-section-label .mkl-label-en {
            font-size: 9px; color: #6B7280; margin-inline-start: auto;
            font-style: italic; direction: ltr;
        }

        @media print {
            html, body { width: 100%; height: auto; }
            .mkl-a4-page { min-height: 0; height: 285mm; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="mkl-a4-page">
        <div class="mkl-voucher-slot">
            @include('Components.voucherMklUsdBody', [
                'voucherType' => $voucherType ?? 'receipt',
                'clientName' => $clientName ?? '',
                'amount' => $amount ?? 0,
                'currency' => $currency ?? '$',
                'created' => $created ?? now(),
                'description' => $description ?? '',
                'isCarPayment' => $isCarPayment ?? false,
                'vin' => $vin ?? '',
                'lot' => $lot ?? '',
                'paidUp' => $paidUp ?? '',
                'rest' => $rest ?? '',
                'config' => $config ?? [],
            ])
        </div>

        <div class="mkl-cut-line"></div>

        <div class="mkl-voucher-slot">
            @include('Components.voucherMklUsdBody', [
                'voucherType' => $voucherType ?? 'receipt',
                'clientName' => $clientName ?? '',
                'amount' => $amount ?? 0,
                'currency' => $currency ?? '$',
                'created' => $created ?? now(),
                'description' => $description ?? '',
                'isCarPayment' => $isCarPayment ?? false,
                'vin' => $vin ?? '',
                'lot' => $lot ?? '',
                'paidUp' => $paidUp ?? '',
                'rest' => $rest ?? '',
                'config' => $config ?? [],
            ])
        </div>
    </div>

    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
</body>
</html>
