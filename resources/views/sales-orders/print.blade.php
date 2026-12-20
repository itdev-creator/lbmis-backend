<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $order->displayNo() }} – {{ __('Sales Confirmation Order') }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; color: #111; margin: 0; background: #f4f4f5; }
        .sheet { background: #fff; width: 210mm; min-height: 297mm; margin: 16px auto; padding: 12mm; }
        .head { display: flex; justify-content: space-between; gap: 16px; }
        .brand { font-size: 22px; font-weight: 700; letter-spacing: .5px; }
        .logo { max-height: 64px; max-width: 240px; object-fit: contain; display: block; }
        .title { font-size: 16px; font-weight: 700; margin-top: 4px; }
        .company { text-align: left; max-width: 60%; }
        .company .name { font-weight: 700; font-size: 12px; }
        .no { font-size: 20px; color: #b91c1c; margin-top: 8px; text-align: right; }
        .line { display: flex; gap: 8px; margin: 6px 0; }
        .line .label { min-width: 110px; }
        .line .value { flex: 1; border-bottom: 1px dotted #555; min-height: 14px; }
        .pay { border: 1px solid #b91c1c; color: #b91c1c; padding: 6px 8px; margin: 10px auto; width: 75%; text-align: center; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #999; padding: 3px 5px; vertical-align: top; }
        th { background: #f1f1f1; }
        td.num { text-align: right; white-space: nowrap; }
        .totals td { font-weight: 700; }
        .section { text-align: center; font-weight: 700; font-size: 14px; margin: 18px 0 6px; border-top: 2px dashed #888; padding-top: 10px; }
        .sign { display: flex; justify-content: space-between; gap: 24px; margin-top: 28px; }
        .sign div { flex: 1; text-align: center; }
        .sign .who { border-bottom: 1px dotted #555; min-height: 16px; }
        .notes { margin-top: 16px; font-size: 9.5px; color: #b91c1c; background: #fef9c3; padding: 6px 8px; }
        .toolbar { text-align: center; margin: 12px; }
        .toolbar button { font-size: 14px; padding: 8px 16px; cursor: pointer; }
        .muted { color: #666; }
        @media print {
            body { background: #fff; }
            .sheet { margin: 0; padding: 0; width: auto; min-height: auto; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">{{ __('Print or save as PDF') }}</button>
    </div>

    <div class="sheet">
        <div class="head">
            <div>
                @if ($company->logo_path)
                    <img src="{{ route('sales-companies.logo', $company) }}" alt="{{ $company->booking_label }}" class="logo">
                @else
                    <div class="brand">{{ strtoupper($company->booking_label) }}</div>
                @endif
                <div class="title">{{ __('SALES CONFIRMATION ORDER') }}</div>
            </div>
            <div class="company">
                <div class="name">{{ strtoupper($company->name) }}@if ($company->registration_no) ({{ $company->registration_no }})@endif</div>
                @if ($company->address)<div>{!! nl2br(e($company->address)) !!}</div>@endif
                @if ($company->phone)<div>{{ __('Tel') }}: {{ $company->phone }}</div>@endif
                @if ($company->website)<div>{{ $company->website }}</div>@endif
                <div class="no">{{ __('No.') }} {{ $order->tr_no ?? __('DRAFT') }}</div>
            </div>
        </div>

        <div class="line"><span class="label">{{ __('Receive from') }} :</span><span class="value">{{ $order->received_from }}</span><span class="label" style="min-width:auto">{{ __('Date') }} :</span><span class="value" style="max-width:160px">{{ $order->order_date->format('d/m/Y') }}</span></div>
        <div class="line"><span class="label">{{ __('Payment detail') }} :</span><span class="value">{{ \App\Models\SalesOrder::PAYMENT_METHODS[$order->payment_method] ?? '' }}@if ($order->payment_reference) — {{ $order->payment_reference }}@endif</span></div>
        <div class="line"><span class="label">{{ __('Quotation ref') }} :</span><span class="value">{{ $order->quotation_ref }}</span><span class="label" style="min-width:auto">{{ __('Amount') }} :</span><span class="value" style="max-width:160px">{{ (float) $order->amount_received > 0 ? \App\Models\SalesOrder::money($order->amount_received) : '' }}</span></div>

        <div class="pay">
            {{ __('All payment to be made payable to') }} <strong>{{ strtoupper($company->bank_payee ?? $company->name) }}</strong>
            @if ($company->bankAccountLines())
                <br>{{ __('Acc info') }}: <strong>{{ implode(' / ', $company->bankAccountLines()) }}</strong>
            @endif
        </div>

        <div style="font-weight:700;margin-top:8px">{{ __('Being payment of deposit for following') }} :</div>
        <table>
            <thead>
                <tr>
                    <th style="width:32%">{{ __('Description') }}</th>
                    <th>{{ __('Details of order') }}</th>
                    <th style="width:9%">{{ __('Quantity') }}</th>
                    <th style="width:15%">{{ __('Unit price (RM)') }}</th>
                    <th style="width:15%">{{ __('Total (RM)') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['description'] }}</td>
                        <td>{{ collect([$row['item']?->model, $row['item']?->details])->filter()->join(' · ') }}</td>
                        <td class="num">{{ $row['item']?->quantity }}</td>
                        <td class="num">{{ $row['item'] ? number_format((float) $row['item']->unit_price, 2) : '' }}</td>
                        <td class="num">{{ $row['item'] ? number_format((float) $row['item']->total, 2) : '' }}</td>
                    </tr>
                @endforeach
                <tr class="totals"><td colspan="3" style="border:none"></td><td>{{ __('Gross total') }}</td><td class="num">RM {{ number_format((float) $order->gross_total, 2) }}</td></tr>
                <tr class="totals"><td colspan="3" style="border:none"></td><td>{{ __('SST') }} ({{ rtrim(rtrim($order->sst_rate, '0'), '.') }}%)</td><td class="num">RM {{ number_format((float) $order->sst_amount, 2) }}</td></tr>
                <tr class="totals"><td colspan="3" style="border:none"></td><td>{{ __('GRAND TOTAL') }}</td><td class="num">RM {{ number_format((float) $order->grand_total, 2) }}</td></tr>
            </tbody>
        </table>

        <div class="section">{{ __('CUSTOMER\'S DETAILS') }}</div>
        <div class="line"><span class="label">{{ __('Name') }} :</span><span class="value">{{ $order->customer_name }}</span><span class="label" style="min-width:auto">{{ __('IC number') }} :</span><span class="value" style="max-width:200px">{{ $order->ic_number }}</span></div>
        <div class="line"><span class="label">{{ __('Contact no') }} :</span><span class="value">{{ $order->contact_no }}</span><span class="label" style="min-width:auto">{{ __('Email') }} :</span><span class="value" style="max-width:200px">{{ $order->email }}</span></div>
        <div class="line"><span class="label">{{ __('Outlet address') }} :</span><span class="value">{!! nl2br(e((string) $order->outlet_address)) !!}</span></div>

        <div class="sign">
            <div><div class="who">{{ $order->salesPerson?->name }}@if ($order->salesPerson?->phone) · {{ $order->salesPerson->phone }}@endif</div>{{ __('SALES PERSON') }}<br><span class="muted">{{ __('Order taken by') }}</span></div>
            <div><div class="who">{{ $order->approver?->name }}@if ($order->approved_at) · {{ $order->approved_at->format('d/m/Y') }}@endif</div>{{ __('SALES MANAGER') }}<br><span class="muted">{{ __('Approved by') }}</span></div>
            <div><div class="who">{{ $order->confirmed_by_name }}@if ($order->confirmed_at) · {{ $order->confirmed_at->format('d/m/Y') }}@endif</div>{{ __('CUSTOMER') }}<br><span class="muted">{{ __('Confirmed by') }}</span></div>
        </div>

        <div class="notes">
            <strong>{{ __('IMPORTANT NOTE') }}</strong>
            @foreach ($notes as $note)
                <div>* {{ $note }}</div>
            @endforeach
        </div>
    </div>
</body>
</html>
