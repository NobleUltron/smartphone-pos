<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt - #{{ $receipt->receiptNumber }}</title>
    <style>
        @page {
            margin: 3mm 4mm;
            size: 80mm 215mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.3;
            color: #000000;
            background: #ffffff;
            margin: 0;
            padding: 0;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }
        .font-mono { font-family: 'Courier New', Courier, monospace; }
        .uppercase { text-transform: uppercase; }

        .header {
            text-align: center;
            margin-bottom: 8px;
        }
        .store-logo {
            max-width: 120px;
            max-height: 55px;
            margin: 0 auto 5px auto;
            display: block;
        }
        .store-name {
            font-size: 14px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .store-details {
            font-size: 10px;
            color: #1f2937;
            line-height: 1.25;
        }
        .refund-banner {
            background: #000000;
            color: #ffffff;
            font-weight: bold;
            padding: 4px;
            margin: 6px 0;
            text-align: center;
            font-size: 11px;
            letter-spacing: 2px;
        }
        .divider {
            border-top: 1px dashed #9ca3af;
            margin: 6px 0;
        }
        .divider-solid {
            border-top: 1px solid #000000;
            margin: 5px 0;
        }
        .meta-table, .items-table, .totals-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5px;
        }
        .meta-table td {
            padding: 1px 0;
            color: #374151;
        }
        .items-table th {
            font-size: 9.5px;
            font-weight: bold;
            color: #6b7280;
            text-transform: uppercase;
            border-bottom: 1px dashed #9ca3af;
            padding-bottom: 3px;
        }
        .items-table td {
            padding: 4px 0;
            vertical-align: top;
        }
        .item-sub {
            font-size: 9px;
            color: #4b5563;
            font-family: 'Courier New', Courier, monospace;
        }
        .totals-table td {
            padding: 2px 0;
        }
        .grand-total td {
            font-size: 13px;
            font-weight: bold;
            color: #000000;
            padding-top: 4px;
        }
        .footer-note {
            font-weight: bold;
            font-size: 10px;
            margin: 8px 0 6px 0;
            letter-spacing: 0.4px;
        }
        .terms {
            font-size: 8.5px;
            color: #4b5563;
            text-align: left;
            margin-top: 4px;
        }
        .terms ul {
            padding-left: 12px;
            margin: 2px 0 0 0;
        }
        .terms li {
            margin-bottom: 1.5px;
        }
        .powered-by {
            font-size: 8.5px;
            color: #9ca3af;
            margin-top: 6px;
            font-family: 'Courier New', Courier, monospace;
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

        // Pure-PHP Code128B barcode for SALE-#
        $barcodeText = 'SALE-' . $receipt->receiptNumber;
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
        $codes = [104];
        $checksum = 104;
        $len = strlen($barcodeText);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($barcodeText[$i]) - 32;
            if ($ord < 0 || $ord > 95) $ord = 0;
            $codes[] = $ord;
            $checksum += $ord * ($i + 1);
        }
        $codes[] = $checksum % 103;
        $codes[] = 106;
    @endphp

    <div class="header">
        @if($logoSrc)
            <img src="{{ $logoSrc }}" class="store-logo" alt="Logo">
        @endif
        <div class="store-name">{{ $receipt->storeName }}</div>
        <div class="store-details">
            @if($receipt->storeAddress)
                <div>{{ $receipt->storeAddress }}</div>
            @endif
            @if($receipt->storePhone)
                <div>Tel: {{ $receipt->storePhone }}</div>
            @endif
        </div>
    </div>

    @if($receipt->isRefunded)
        <div class="refund-banner">*** REFUNDED ***</div>
    @endif

    <table class="meta-table font-mono">
        <tr>
            <td>Receipt #:</td>
            <td class="text-right font-bold" style="color: #000000;">{{ $receipt->receiptNumber }}</td>
        </tr>
        <tr>
            <td>Date:</td>
            <td class="text-right" style="color: #000000;">{{ $receipt->dateTime }}</td>
        </tr>
        <tr>
            <td>Cashier:</td>
            <td class="text-right" style="color: #000000;">{{ $receipt->cashierName }}</td>
        </tr>
        @if($receipt->customerName)
            <tr>
                <td style="padding-top: 3px; border-top: 1px solid #f3f4f6;">Customer:</td>
                <td class="text-right font-bold" style="color: #000000; padding-top: 3px; border-top: 1px solid #f3f4f6;">{{ $receipt->customerName }}</td>
            </tr>
            @if($showCustomerPhone)
                <tr>
                    <td>Phone:</td>
                    <td class="text-right" style="color: #000000;">{{ $receipt->customerPhone }}</td>
                </tr>
            @endif
        @elseif($receipt->dealerName)
            <tr>
                <td style="padding-top: 3px; border-top: 1px solid #f3f4f6;">Partner/Dealer:</td>
                <td class="text-right font-bold" style="color: #000000; padding-top: 3px; border-top: 1px solid #f3f4f6;">{{ $receipt->dealerName }}</td>
            </tr>
            @if($receipt->dealerPhone)
                <tr>
                    <td>Phone:</td>
                    <td class="text-right" style="color: #000000;">{{ $receipt->dealerPhone }}</td>
                </tr>
            @endif
        @endif
    </table>

    <div class="divider"></div>

    <table class="items-table">
        <thead>
            <tr>
                <th class="text-left">Item Description</th>
                <th class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($receipt->items as $item)
                <tr>
                    <td>
                        <div class="font-bold">{{ $item['description'] }}</div>
                        @if(!empty($item['imei']))
                            <div class="item-sub">IMEI: {{ $item['imei'] }}</div>
                        @elseif($item['quantity'] > 1)
                            <div class="item-sub">Qty: {{ $item['quantity'] }} @ {{ number_format($item['unit_price']) }}</div>
                        @endif
                        @if(!empty($item['warranty_months']) && $item['warranty_months'] > 0)
                            <div class="item-sub">WTY: {{ $item['warranty_months'] }} Months</div>
                        @endif
                        @if(!empty($item['notes']))
                            <div class="item-sub" style="font-weight: bold; font-style: italic;">{{ $item['notes'] }}</div>
                        @endif
                    </td>
                    <td class="text-right font-bold font-mono">
                        {{ number_format($item['total_price']) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="divider"></div>

    <table class="totals-table">
        <tr>
            <td>Subtotal</td>
            <td class="text-right font-mono">{{ $receipt->currency }} {{ number_format($receipt->subtotal) }}</td>
        </tr>
        @if($receipt->discount > 0)
            <tr>
                <td>Discount</td>
                <td class="text-right font-mono" style="color: #e11d48;">-{{ $receipt->currency }} {{ number_format($receipt->discount) }}</td>
            </tr>
        @endif
        @if($receipt->tradeInValue > 0)
            <tr>
                <td>Trade-In @if(!empty($receipt->tradeInDevice))({{ $receipt->tradeInDevice }})@endif</td>
                <td class="text-right font-mono" style="color: #2563eb;">-{{ $receipt->currency }} {{ number_format($receipt->tradeInValue) }}</td>
            </tr>
        @endif
        <tr>
            <td colspan="2"><div class="divider-solid"></div></td>
        </tr>
        <tr class="grand-total">
            <td class="uppercase">Total</td>
            <td class="text-right font-mono">{{ $receipt->currency }} {{ number_format($receipt->finalAmount) }}</td>
        </tr>
    </table>

    <div class="divider"></div>

    <table class="meta-table font-mono" style="margin-bottom: 6px;">
        <tr>
            <td>Payment Method:</td>
            <td class="text-right font-bold" style="color: #000000;">{{ $receipt->paymentMethod }}</td>
        </tr>
        <tr>
            <td>Payment Status:</td>
            <td class="text-right font-bold uppercase" style="color: #000000;">{{ $receipt->paymentStatus }}</td>
        </tr>
        @if(strtolower($receipt->paymentMethod) === 'cash' && $receipt->tenderedAmount > 0)
            <tr>
                <td colspan="2"><div class="divider"></div></td>
            </tr>
            <tr>
                <td>Tendered Amount:</td>
                <td class="text-right font-bold" style="color: #000000;">{{ $receipt->currency }} {{ number_format($receipt->tenderedAmount) }}</td>
            </tr>
            <tr>
                <td>Change Due:</td>
                <td class="text-right font-bold" style="color: #000000;">{{ $receipt->currency }} {{ number_format($receipt->changeDue) }}</td>
            </tr>
        @elseif(strtolower($receipt->paymentMethod) === 'layaway' || $receipt->isRepair)
            <tr>
                <td colspan="2"><div class="divider"></div></td>
            </tr>
            <tr>
                <td>Total Paid:</td>
                <td class="text-right font-bold" style="color: #000000;">{{ $receipt->currency }} {{ number_format($receipt->layawayPaid) }}</td>
            </tr>
            <tr>
                <td>Balance Due:</td>
                <td class="text-right font-bold" style="color: #000000;">{{ $receipt->currency }} {{ number_format($receipt->layawayBalance) }}</td>
            </tr>
        @endif
    </table>

    <div class="text-center">
        <div class="footer-note uppercase">{{ $receipt->footerNote }}</div>

        @if(!empty($receipt->termsConditions))
            <div class="terms">
                <div class="font-bold uppercase text-center" style="margin-bottom: 2px;">Terms &amp; Conditions</div>
                <ul>
                    @foreach($receipt->termsConditions as $term)
                        <li>{{ $term }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="powered-by">Powered by SmartPOS</div>

        <div style="margin-top: 8px; text-align: center;">
            <table style="border-collapse: collapse; margin: 0 auto;" cellpadding="0" cellspacing="0">
                <tr>
                    @foreach($codes as $code)
                        @php $pat = $c128Patterns[$code] ?? '212222'; @endphp
                        @for($j = 0; $j < strlen($pat); $j++)
                            @php $w = (int) $pat[$j]; @endphp
                            <td style="width: {{ $w * 1.15 }}px; height: 26px; padding: 0; background: {{ $j % 2 === 0 ? '#000000' : 'transparent' }};"></td>
                        @endfor
                    @endforeach
                </tr>
            </table>
            <div class="font-mono" style="font-size: 8.5px; color: #000000; margin-top: 2px;">{{ $barcodeText }}</div>
        </div>
    </div>

</body>
</html>
