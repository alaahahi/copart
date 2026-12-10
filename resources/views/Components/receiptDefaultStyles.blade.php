<style>
    @page { size: A4; margin: 8mm; }
    * { box-sizing: border-box; }
    html, body {
        margin: 0;
        padding: 0;
        background: #e2e8f0;
        color: #0F172A;
        font-family: "Segoe UI", Tahoma, Arial, sans-serif;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    /* ─── Page layout ─── */
    .rv-page { width: 100%; }
    .rv-sheet { background: #fff; border: 1px solid #CBD5E1; overflow: hidden; position: relative; }
    .rv-cut {
        display: flex; align-items: center; gap: 10px;
        margin: 6px 0; color: #94a3b8;
        font-size: 9px; font-weight: 700; letter-spacing: .14em;
    }
    .rv-cut::before, .rv-cut::after {
        content: ""; flex: 1; border-bottom: 1px dashed #94a3b8;
    }

    /* ─── Header ─── */
    .rv-head {
        background: #0E2550;
        padding: 10px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        direction: ltr;
        position: relative;
    }
    .rv-logos { display: flex; align-items: center; gap: 8px; }
    .rv-logo-copart {
        background: white; border-radius: 3px; padding: 2px 7px;
        font-size: 11px; font-weight: 900; color: #E05A00; letter-spacing: -.5px;
    }
    .rv-logo-manheim {
        background: #E8A000; border-radius: 3px; padding: 2px 7px;
        font-size: 8px; font-weight: 800; color: white; letter-spacing: .5px;
    }
    .rv-logo-aa {
        background: white; border-radius: 50%; width: 26px; height: 26px;
        display: flex; align-items: center; justify-content: center;
        font-size: 10px; font-weight: 900; color: #0E2550;
    }
    .rv-title { text-align: center; }
    .rv-title-ar { color: white; font-size: 20px; font-weight: 900; line-height: 1.1; }
    .rv-title-en {
        color: rgba(255,255,255,.4); font-size: 7px;
        letter-spacing: 2px; margin-top: 3px;
    }
    .rv-brand { text-align: right; min-width: 110px; }
    .rv-brand-name { font-size: 15px; font-weight: 900; color: white; line-height: 1; }
    .rv-brand-sub {
        font-size: 6.5px; font-weight: 600;
        color: rgba(255,255,255,.45); letter-spacing: 2px; margin-top: 3px;
    }
    .rv-copy-label {
        position: absolute; top: 8px; left: 20px;
        font-size: 8px; font-weight: 700; color: rgba(255,255,255,.4); letter-spacing: 1px;
    }

    /* ─── Meta bar ─── */
    .rv-meta {
        background: white; padding: 7px 20px;
        display: flex; align-items: center; justify-content: space-between;
        direction: rtl; border-bottom: 1.5px solid #E9EDF3;
    }
    .rv-amount-pill {
        background: #0E2550; color: white; border-radius: 6px;
        padding: 4px 14px; display: flex; align-items: baseline; gap: 4px; direction: ltr;
    }
    .rv-amount-pill strong { font-size: 15px; font-weight: 800; }
    .rv-amount-pill span { font-size: 8px; font-weight: 500; opacity: .6; }
    .rv-meta-left { display: flex; align-items: center; gap: 8px; }
    .rv-meta-type { font-size: 9px; color: #64748B; }
    .rv-meta-right { display: flex; align-items: center; gap: 10px; direction: ltr; }
    .rv-meta-item { display: flex; align-items: center; gap: 5px; }
    .rv-meta-item > span { font-size: 7.5px; color: #94A3B8; }
    .rv-pill {
        border: 1.5px solid #0E2550; border-radius: 20px;
        padding: 2px 10px; font-size: 11px; font-weight: 700; color: #0E2550;
    }

    /* ─── Fields ─── */
    .rv-fields {
        padding: 10px 20px 6px; display: flex;
        flex-direction: column; gap: 7px;
        direction: rtl; background: #F8FAFC;
    }
    .rv-row { display: flex; gap: 14px; }
    .rv-field { flex: 1; }
    .rv-label {
        font-size: 7px; color: #94A3B8; font-weight: 500;
        letter-spacing: .5px; margin-bottom: 3px; white-space: nowrap;
    }
    .rv-value {
        font-size: 12px; color: #0F172A; font-weight: 500;
        border-bottom: 1.5px solid #E2E8F0; padding-bottom: 5px; min-height: 22px;
        display: flex; align-items: center; flex-wrap: wrap; gap: 5px;
    }
    .rv-chip {
        display: inline-block; padding: 1px 6px;
        border: 1px solid #CBD5E1; background: #F1F5F9;
        font-size: 10px; font-weight: 700; border-radius: 3px;
    }

    /* ─── Signature ─── */
    .rv-sign-row {
        display: flex; justify-content: flex-end;
        padding: 8px 20px; border-top: 1.5px solid #E9EDF3; background: white;
    }
    .rv-sign { width: 170px; text-align: center; }
    .rv-sign-hint { font-size: 7px; color: #CBD5E1; margin-bottom: 18px; }
    .rv-sign-line {
        border-top: 1.5px solid #CBD5E1; padding-top: 5px;
        font-size: 10px; font-weight: 700; color: #334155;
    }

    /* ─── Footer ─── */
    .rv-foot {
        background: #0E2550; padding: 7px 20px;
        display: flex; align-items: center; justify-content: space-between; direction: ltr;
    }
    .rv-foot-phone { color: rgba(255,255,255,.65); font-size: 11px; display: flex; align-items: center; gap: 5px; }
    .rv-foot-address { color: #93C5FD; font-size: 11px; font-weight: 600; letter-spacing: .5px; }

    @media print {
        html, body { background: #fff; }
        .rv-sheet { break-inside: avoid; }
    }
</style>
