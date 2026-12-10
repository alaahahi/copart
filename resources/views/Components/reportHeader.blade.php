{{-- Professional ERP report header: one branding logo + titles (not voucher/MKL multi-logo). --}}
@php
    $cfg = $config ?? null;
    if ($cfg instanceof \App\Models\SystemConfig) {
        $appLogoStored = $cfg->app_logo;
        $firstTitle = $cfg->first_title_ar;
        $secondTitle = $cfg->second_title_ar;
    } else {
        $cfgArr = is_array($cfg) ? $cfg : [];
        $appLogoStored = $cfgArr['app_logo'] ?? null;
        $firstTitle = $cfgArr['first_title_ar'] ?? null;
        $secondTitle = $cfgArr['second_title_ar'] ?? null;
    }

    if (empty($appLogoStored) || empty($firstTitle)) {
        $fresh = app(\App\Services\SystemConfigService::class)->current();
        $appLogoStored = $appLogoStored ?: $fresh->app_logo;
        $firstTitle = $firstTitle ?: $fresh->first_title_ar;
        $secondTitle = $secondTitle ?: $fresh->second_title_ar;
    }

    $resolvedLogo = app(\App\Services\SystemBrandingService::class)->resolve($appLogoStored);

    // Embed as base64 so the image is always visible in print/PDF regardless of URL accessibility.
    $embedLogoBase64 = function (?string $relPath): ?string {
        if (! $relPath) {
            return null;
        }
        $urlPath = parse_url(str_replace('\\', '/', $relPath), PHP_URL_PATH) ?? $relPath;
        $absPath = public_path(ltrim($urlPath, '/'));
        if (! file_exists($absPath)) {
            return null;
        }
        $mime = mime_content_type($absPath) ?: 'image/png';
        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($absPath));
    };

    $logoUrl = $embedLogoBase64($resolvedLogo)
        ?? $embedLogoBase64('/img/logo-color.png')
        ?? $embedLogoBase64('/img/logo.jpg')
        ?? \App\Helpers\Help::publicAssetUrl($resolvedLogo);

    $appName = \App\Support\Branding::resolveName((string) ($firstTitle ?? ''));
    $appSub = $secondTitle ?: null;
    $reportTitle = $title ?? 'تقرير';
    $reportSubtitle = $subtitle ?? null;
@endphp
<header class="erp-report-header" dir="rtl">
    <div class="erp-report-header__row">
        <div class="erp-report-header__brand">
            @if($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ $appName }}" class="erp-report-header__logo">
            @else
                <div class="erp-report-header__names">
                    <p class="erp-report-header__app-name">{{ $appName }}</p>
                    @if($appSub)
                        <p class="erp-report-header__app-sub">{{ $appSub }}</p>
                    @endif
                </div>
            @endif
        </div>
        <div class="erp-report-header__title-block">
            <h1 class="erp-report-header__title">{{ $reportTitle }}</h1>
            @if($reportSubtitle)
                <p class="erp-report-header__subtitle">{{ $reportSubtitle }}</p>
            @endif
        </div>
        <div class="erp-report-header__meta">
            <div><strong>تاريخ الطباعة:</strong> {{ date('d-m-Y') }}</div>
            @isset($meta)
                {!! $meta !!}
            @endisset
        </div>
    </div>
</header>
