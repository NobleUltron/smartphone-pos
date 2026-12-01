<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt #{{ $receipt->receiptNumber }} - A4 Invoice</title>
    <style>
        @page {
            margin: 10mm 12mm;
            size: a4 portrait;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #0f172a;
            background: #ffffff;
            margin: 0;
            padding: 0;
        }
        .font-mono {
            font-family: 'Courier New', Courier, monospace;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }

        /* Header */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header-table td {
            vertical-align: top;
            padding-bottom: 10px;
        }
        .store-brand-table {
            border-collapse: collapse;
        }
        .store-brand-table td {
            vertical-align: top;
            padding: 0;
        }
        .store-logo {
            max-height: 46px;
            max-width: 130px;
            margin-right: 10px;
            border-radius: 6px;
        }
        .store-title {
            font-size: 19px;
            font-weight: 800;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: -0.2px;
            line-height: 1.05;
            margin-bottom: 3px;
        }
        .store-sub {
            font-size: 10px;
            color: #475569;
            line-height: 1.35;
        }
        .doc-pill {
            display: inline-block;
            background: #0f172a;
            color: #ffffff;
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1.2px;
            padding: 3px 9px;
            border-radius: 4px;
            margin-bottom: 5px;
        }
        .doc-meta {
            font-size: 10px;
            color: #475569;
            text-align: right;
            line-height: 1.45;
        }
        .doc-meta strong {
            color: #0f172a;
        }
        .status-badge {
            display: inline-block;
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            padding: 2px 6px;
            border-radius: 4px;
            margin-top: 3px;
        }
        .status-paid { background: #dcfce7; color: #166534; }
        .status-partial { background: #fef9c3; color: #854d0e; }
        .status-refunded { background: #fee2e2; color: #991b1b; }
        .status-pending { background: #f1f5f9; color: #475569; }

        /* Customer & Payment Info Cards */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .meta-table td {
            vertical-align: top;
            width: 50%;
        }
        .info-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            padding: 9px 11px;
            min-height: 66px;
        }
        .info-label {
            font-size: 8.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            color: #94a3b8;
            margin-bottom: 3px;
        }
        .client-name {
            font-size: 11.5px;
            font-weight: 800;
            color: #0f172a;
        }
        .info-line {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .kv-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kv-table td {
            padding: 1.5px 0;
            font-size: 10px;
            color: #334155;
        }
        .kv-table td.kv-val {
            text-align: right;
            font-weight: 700;
            color: #0f172a;
        }

        /* Items Table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .items-table thead tr {
            background: #0f172a;
        }
        .items-table th {
            background: #0f172a;
            color: #ffffff;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 7px 8px;
            text-align: left;
            white-space: nowrap;
        }
        .items-table td {
            padding: 8px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 10.5px;
            vertical-align: middle;
        }
        .item-name {
            font-weight: 700;
            color: #0f172a;
            font-size: 11px;
        }
        .item-notes {
            font-size: 9.5px;
            color: #64748b;
            font-style: italic;
            margin-top: 2px;
        }
        .imei-badge {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 2px 6px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 9.5px;
            font-weight: 700;
            color: #1e293b;
        }
        .warranty-pill {
            display: inline-block;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #047857;
            font-size: 9.5px;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 4px;
            white-space: nowrap;
        }

        /* Full-Width Financial Summary Card */
        .summary-card {
            width: 100%;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 12px;
            page-break-inside: avoid;
        }
        .summary-top {
            background: #f8fafc;
            padding: 8px 12px;
        }
        .summary-row-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-row-table td {
            padding: 2.5px 0;
            font-size: 10.5px;
        }
        .summary-grand-bar {
            background: #0f172a;
            color: #ffffff;
            padding: 9px 12px;
        }
        .summary-grand-bar td {
            color: #ffffff;
            vertical-align: middle;
        }
        .summary-bottom {
            background: #ffffff;
            border-top: 1px solid #e2e8f0;
            padding: 7px 12px;
        }

        /* Terms */
        .terms-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 7px;
            padding: 9px 11px;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .terms-title {
            font-size: 9.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #1e293b;
            margin-bottom: 5px;
        }
        .terms-table {
            width: 100%;
            border-collapse: collapse;
        }
        .terms-table td {
            width: 50%;
            vertical-align: top;
            font-size: 9.5px;
            color: #475569;
            line-height: 1.4;
            padding: 1.5px 8px 1.5px 0;
        }

        /* Signatures */
        .signatures-table {
            width: 100%;
            border-collapse: collapse;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            margin-top: 6px;
            page-break-inside: avoid;
        }
        .signatures-table td {
            width: 50%;
            vertical-align: top;
            text-align: center;
            padding: 22px 16px 4px 16px;
        }
        .sig-line {
            border-top: 1px solid #94a3b8;
            padding-top: 5px;
        }
        .sig-label {
            font-size: 10px;
            font-weight: 700;
            color: #0f172a;
        }
        .sig-sub {
            font-size: 8.5px;
            color: #64748b;
            margin-top: 1px;
        }

        /* Footer & Barcode */
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            border-top: 1px dashed #e2e8f0;
            padding-top: 6px;
            page-break-inside: avoid;
        }
        .footer-table td {
            vertical-align: middle;
            padding-top: 6px;
            font-size: 8.5px;
            color: #94a3b8;
        }
    </style>
</head>
<body>

    @php
        $logoSrc = null;
        if (!empty($receipt->storeLogo)) {
            $clean = ltrim($receipt->storeLogo, '/\\');
            if (str_starts_with($receipt->storeLogo, 'data:image')) {
                $logoSrc = $receipt->storeLogo;
            } elseif (file_exists(public_path($clean))) {
                $logoSrc = public_path($clean);
            } elseif (file_exists(storage_path('app/public/' . str_replace(['storage/', 'public/'], '', $clean)))) {
                $logoSrc = storage_path('app/public/' . str_replace(['storage/', 'public/'], '', $clean));
            }
        }

        $showCustomerPhone = !empty($receipt->customerPhone)
            && !str_starts_with(strtoupper((string) $receipt->customerPhone), 'WALKIN-');

        $termsList = !empty($receipt->termsConditions) && count($receipt->termsConditions) > 0
            ? array_values($receipt->termsConditions)
            : [
                'Warranty claims strictly require presentation of this original tax invoice by the original purchaser.',
                'Device IMEI and serial number must match store records; damaged or removed warranty seals void coverage.',
                'Warranty strictly covers manufacturer hardware faults and component failure under normal recommended use.',
                'Physical impact, drops, cracked screens, casing pressure damage, or liquid intrusion void all warranty.',
                'Unauthorized third-party repair, unapproved casing disassembly, jailbreaking, or OS tampering voids warranty.',
                'Goods once inspected and accepted in good working condition are not refundable for cash.',
                'Batteries, power adapters, charging cables, and consumable accessories carry a limited 30-day warranty.',
                'All warranty assessment claims require a 24-72 hour diagnostic period prior to repair or replacement.',
            ];
        $termRows = array_chunk($termsList, 2);

        // Pure-PHP Code128B SVG generator for INV-# barcode
        $barcodeText = 'INV-' . $receipt->receiptNumber;
        $c128Patterns = [
            '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
            '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
            '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
            '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
            '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
            '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
            '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
            '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
            '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
            '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
            '114131','311141','411131','211412','211214','211232','2331112',
        ];
        $codes = [104]; // Start B
        $checksum = 104;
        $len = strlen($barcodeText);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($barcodeText[$i]) - 32;
            if ($ord < 0 || $ord > 95) $ord = 0;
            $codes[] = $ord;
            $checksum += $ord * ($i + 1);
        }
        $codes[] = $checksum % 103;
        $codes[] = 106; // Stop

        $bars = [];
        $xPos = 0;
        foreach ($codes as $code) {
            $pat = $c128Patterns[$code] ?? '212222';
            $pLen = strlen($pat);
            for ($j = 0; $j < $pLen; $j++) {
                $w = (int) $pat[$j];
                if ($j % 2 === 0) {
                    $bars[] = [$xPos, $w];
                }
                $xPos += $w;
            }
        }
        $svgWidth = max(1, $xPos);
    @endphp

    <!-- Top Header -->
    <table class="header-table">
        <tr>
            <td style="width: 58%;">
                <table class="store-brand-table">
                    <tr>
                        @if($logoSrc)
                            <td>
                                <img src="{{ $logoSrc }}" class="store-logo" alt="Logo">
                            </td>
                        @endif
                        <td>
                            <div class="store-title">{{ $receipt->storeName }}</div>
                            <div class="store-sub">
                                @if($receipt->storeAddress)
                                    {{ $receipt->storeAddress }}<br>
                                @endif
                                @if($receipt->storePhone)
                                    Tel: {{ $receipt->storePhone }}
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 42%; text-align: right;">
                <div class="doc-pill">Retail Sales Receipt</div>
                <div class="doc-meta">
                    <div class="font-mono">Receipt #: <strong>#{{ $receipt->receiptNumber }}</strong></div>
                    <div class="font-mono">Date: <strong>{{ $receipt->dateTime }}</strong></div>
                    <div class="font-mono">Sales Rep: <strong>{{ $receipt->cashierName }}</strong></div>
                    <div>
                        @if($receipt->isRefunded)
                            <span class="status-badge status-refunded">Refunded</span>
                        @elseif(strtolower($receipt->paymentStatus) === 'partial')
                            <span class="status-badge status-partial">Partial Payment</span>
                        @elseif(strtolower($receipt->paymentStatus) === 'pending')
                            <span class="status-badge status-pending">Pending</span>
                        @else
                            <span class="status-badge status-paid">{{ strtoupper($receipt->paymentStatus) }}</span>
                        @endif
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <!-- Customer & Payment Info Cards -->
    <table class="meta-table">
        <tr>
            <td style="padding-right: 6px;">
                <div class="info-box">
                    <div class="info-label">Billed To (Customer)</div>
                    <div class="client-name">{{ $receipt->customerName ?: 'Walk-in Customer' }}</div>
                    @if($showCustomerPhone)
                        <div class="info-line font-mono">Tel: {{ $receipt->customerPhone }}</div>
                    @endif
                    @if($receipt->dealerName)
                        <div class="info-line" style="color: #4338ca; font-weight: 700;">
                            Partner/Dealer: {{ $receipt->dealerName }} @if($receipt->dealerPhone)({{ $receipt->dealerPhone }})@endif
                        </div>
                    @endif
                </div>
            </td>
            <td style="padding-left: 6px;">
                <div class="info-box">
                    <div class="info-label">Payment &amp; Order Info</div>
                    <table class="kv-table">
                        <tr>
                            <td>Payment Method:</td>
                            <td class="kv-val">{{ $receipt->paymentMethod }}</td>
                        </tr>
                        <tr>
                            <td>Currency:</td>
                            <td class="kv-val">{{ $receipt->currency }}</td>
                        </tr>
                        @if($receipt->isRepair)
                            <tr>
                                <td style="color: #4338ca;">Repair Ticket:</td>
                                <td class="kv-val" style="color: #4338ca;">#{{ $receipt->repairCode }}</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <!-- Products & IMEI Warranty Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 4%;" class="text-center">#</th>
                <th style="width: 34%;">Item &amp; Specifications</th>
                <th style="width: 21%;">IMEI / Serial Number</th>
                <th style="width: 11%;" class="text-center">Warranty</th>
                <th style="width: 13%;" class="text-right">Unit Price ({{ $receipt->currency }})</th>
                <th style="width: 5%;" class="text-center">Qty</th>
                <th style="width: 12%;" class="text-right">Total ({{ $receipt->currency }})</th>
            </tr>
        </thead>
        <tbody>
            @foreach($receipt->items as $idx => $item)
                <tr>
                    <td class="text-center font-mono" style="color: #94a3b8;">{{ $idx + 1 }}</td>
                    <td>
                        <div class="item-name">{{ $item['description'] }}</div>
                        @if(!empty($item['notes']))
                            <div class="item-notes">{!! nl2br(e($item['notes'])) !!}</div>
                        @endif
                    </td>
                    <td>
                        @if(!empty($item['imei']))
                            <span class="imei-badge">{{ $item['imei'] }}</span>
                        @else
                            <span style="color: #94a3b8; font-style: italic; font-size: 9.5px;">Standard Stock</span>
                        @endif
                    </td>
                    <td class="text-center">
                        @if(!empty($item['warranty_months']) && $item['warranty_months'] > 0)
                            <span class="warranty-pill">{{ $item['warranty_months'] }} Mo</span>
                        @else
                            <span style="color: #94a3b8; font-size: 9.5px;">None</span>
                        @endif
                    </td>
                    <td class="text-right font-mono" style="white-space: nowrap;">{{ number_format($item['unit_price']) }}</td>
                    <td class="text-center" style="font-weight: 700;">{{ $item['quantity'] }}</td>
                    <td class="text-right font-mono" style="font-weight: 700; white-space: nowrap;">{{ number_format($item['total_price']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <!-- Full-Width Financial Summary Breakdown -->
    <div class="summary-card">
        <div class="summary-top">
            <table class="summary-row-table">
                <tr>
                    <td style="font-weight: 600; color: #334155;">Subtotal</td>
                    <td class="text-right font-mono" style="font-weight: 700; font-size: 11.5px; color: #0f172a;">
                        {{ $receipt->currency }} {{ number_format($receipt->subtotal) }}
                    </td>
                </tr>
                @if($receipt->discount > 0)
                    <tr>
                        <td style="font-weight: 600; color: #e11d48; border-top: 1px solid #f1f5f9; padding-top: 4px;">Discount / Markdown</td>
                        <td class="text-right font-mono" style="font-weight: 700; color: #e11d48; border-top: 1px solid #f1f5f9; padding-top: 4px;">
                            -{{ $receipt->currency }} {{ number_format($receipt->discount) }}
                        </td>
                    </tr>
                @endif
                @if($receipt->tradeInValue > 0)
                    <tr>
                        <td style="font-weight: 700; color: #2563eb; border-top: 1px solid #f1f5f9; padding-top: 4px;">
                            Trade-in Allowance
                            @if(!empty($receipt->tradeInDevice))
                                <div style="font-size: 9.5px; font-weight: 400; color: #64748b;">&rarr; Device: {{ $receipt->tradeInDevice }}</div>
                            @endif
                        </td>
                        <td class="text-right font-mono" style="font-weight: 700; color: #2563eb; border-top: 1px solid #f1f5f9; padding-top: 4px;">
                            -{{ $receipt->currency }} {{ number_format($receipt->tradeInValue) }}
                        </td>
                    </tr>
                @endif
            </table>
        </div>

        <div class="summary-grand-bar">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.7px;">TOTAL DUE</td>
                    <td class="text-right font-mono" style="font-size: 17px; font-weight: 900;">
                        {{ $receipt->currency }} {{ number_format($receipt->finalAmount) }}
                    </td>
                </tr>
            </table>
        </div>

        @if((strtolower($receipt->paymentMethod) === 'cash' && $receipt->tenderedAmount > 0) || strtolower($receipt->paymentMethod) === 'layaway' || $receipt->isRepair)
            <div class="summary-bottom">
                <table class="summary-row-table">
                    @if(strtolower($receipt->paymentMethod) === 'cash' && $receipt->tenderedAmount > 0)
                        <tr>
                            <td style="color: #475569;">Amount Tendered ({{ $receipt->paymentMethod }})</td>
                            <td class="text-right font-mono" style="font-weight: 700; color: #0f172a;">
                                {{ $receipt->currency }} {{ number_format($receipt->tenderedAmount) }}
                            </td>
                        </tr>
                        <tr>
                            <td style="color: #047857; font-weight: 700; border-top: 1px solid #f1f5f9; padding-top: 4px;">Change Returned</td>
                            <td class="text-right font-mono" style="color: #047857; font-weight: 800; font-size: 11.5px; border-top: 1px solid #f1f5f9; padding-top: 4px;">
                                {{ $receipt->currency }} {{ number_format($receipt->changeDue) }}
                            </td>
                        </tr>
                    @elseif(strtolower($receipt->paymentMethod) === 'layaway' || $receipt->isRepair)
                        <tr>
                            <td style="color: #475569;">Total Paid to Date</td>
                            <td class="text-right font-mono" style="font-weight: 700; color: #0f172a;">
                                {{ $receipt->currency }} {{ number_format($receipt->layawayPaid) }}
                            </td>
                        </tr>
                        <tr>
                            <td style="color: #e11d48; font-weight: 700; border-top: 1px solid #f1f5f9; padding-top: 4px;">Remaining Balance Due</td>
                            <td class="text-right font-mono" style="color: #e11d48; font-weight: 800; font-size: 11.5px; border-top: 1px solid #f1f5f9; padding-top: 4px;">
                                {{ $receipt->currency }} {{ number_format($receipt->layawayBalance) }}
                            </td>
                        </tr>
                    @endif
                </table>
            </div>
        @endif
    </div>

    <!-- Official Warranty Policy & Store Terms -->
    <div class="terms-card">
        <div class="terms-title">Official Warranty Policy &amp; Store Terms</div>
        <table class="terms-table">
            @foreach($termRows as $pair)
                <tr>
                    <td>&bull; {{ $pair[0] }}</td>
                    <td>@if(isset($pair[1])) &bull; {{ $pair[1] }} @endif</td>
                </tr>
            @endforeach
        </table>
    </div>

    <!-- Official Signatures & Stamp Block -->
    <table class="signatures-table">
        <tr>
            <td>
                <div class="sig-line">
                    <div class="sig-label">Customer Acceptance Signature</div>
                    <div class="sig-sub">I confirm items received in good order &amp; accept warranty terms</div>
                </div>
            </td>
            <td>
                <div class="sig-line">
                    <div class="sig-label">Authorized Signature &amp; Official Stamp</div>
                    <div class="sig-sub">{{ $receipt->storeName }} Sales &amp; Verification Desk</div>
                </div>
            </td>
        </tr>
    </table>

    <!-- Bottom Footer & Barcode -->
    <table class="footer-table">
        <tr>
            <td style="width: 72%;">
                @if(!empty($receipt->footerNote)){{ $receipt->footerNote }} &bull; @endif{{ $receipt->storeName }} &bull; Official Sales &amp; Warranty Document
            </td>
            <td style="width: 28%; text-align: right;">
                <div style="display: inline-block; text-align: center;">
                    <table style="border-collapse: collapse; margin: 0 auto;" cellpadding="0" cellspacing="0">
                        <tr>
                            @foreach($codes as $code)
                                @php $pat = $c128Patterns[$code] ?? '212222'; @endphp
                                @for($j = 0; $j < strlen($pat); $j++)
                                    @php $w = (int) $pat[$j]; @endphp
                                    <td style="width: {{ $w * 1.1 }}px; height: 20px; padding: 0; background: {{ $j % 2 === 0 ? '#334155' : 'transparent' }};"></td>
                                @endfor
                            @endforeach
                        </tr>
                    </table>
                    <div class="font-mono" style="font-size: 7.5px; color: #334155; margin-top: 2px;">{{ $barcodeText }}</div>
                </div>
            </td>
        </tr>
    </table>

</body>
</html>
