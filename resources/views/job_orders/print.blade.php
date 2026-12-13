<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $jobOrder->job_number }} · {{ config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #1c2530; margin: 0; background: #f3f5f8; font-size: 14px; }
        .sheet { max-width: 800px; margin: 1.5rem auto; background: #fff; padding: 2rem 2.25rem; border: 1px solid #e3e7ee; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #e8590c; padding-bottom: 1rem; }
        h1 { margin: 0; font-size: 1.5rem; }
        h2 { font-size: 1rem; margin: 1.5rem 0 .5rem; text-transform: uppercase; letter-spacing: .04em; color: #667085; }
        .muted { color: #667085; }
        .right { text-align: right; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-top: 1rem; }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: .25rem 1rem; margin: 0; }
        dt { color: #667085; }
        dd { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .45rem .5rem; border-bottom: 1px solid #e3e7ee; text-align: left; }
        th { font-size: .8rem; text-transform: uppercase; color: #667085; }
        .num { text-align: right; white-space: nowrap; }
        tfoot td { border: 0; padding: .25rem .5rem; }
        .total td { font-size: 1.1rem; font-weight: 700; border-top: 2px solid #1c2530; }
        .stamp { display: inline-block; padding: .2rem .6rem; border: 2px solid; border-radius: 4px; font-weight: 700; text-transform: uppercase; }
        .stamp.paid { color: #1b7f4b; } .stamp.partial { color: #a15c00; } .stamp.unpaid { color: #b42318; }
        .sign { display: grid; grid-template-columns: 1fr 1fr; gap: 3rem; margin-top: 3rem; }
        .sign div { border-top: 1px solid #1c2530; padding-top: .3rem; text-align: center; color: #667085; }
        .toolbar { max-width: 800px; margin: 1rem auto 0; display: flex; gap: .5rem; justify-content: flex-end; }
        .toolbar button, .toolbar a { font: inherit; padding: .5rem 1rem; border-radius: 8px; border: 1px solid #e3e7ee; background: #fff; color: #1c2530; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #e8590c; color: #fff; border-color: #e8590c; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; border: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('job-orders.show', $jobOrder) }}">Back</a>
        <button type="button" onclick="window.print()">Print</button>
    </div>

    <div class="sheet">
        <header>
            <div>
                <h1>{{ config('app.name') }}</h1>
                @if (config('app.shop_address'))<div class="muted">{{ config('app.shop_address') }}</div>@endif
                @if (config('app.shop_phone'))<div class="muted">{{ config('app.shop_phone') }}</div>@endif
            </div>
            <div class="right">
                <h1>{{ $jobOrder->job_number }}</h1>
                <div class="muted">Job order / Service receipt</div>
                <div>{{ $jobOrder->service_date->format('F j, Y') }}</div>
            </div>
        </header>

        <div class="grid">
            <dl>
                <dt>Customer</dt><dd>{{ $jobOrder->motorcycle->customer->full_name }}</dd>
                <dt>Phone</dt><dd>{{ $jobOrder->motorcycle->customer->phone ?: '-' }}</dd>
                <dt>Address</dt><dd>{{ $jobOrder->motorcycle->customer->address ?: '-' }}</dd>
            </dl>
            <dl>
                <dt>Motorcycle</dt><dd>{{ $jobOrder->motorcycle->motorcycleModel->label() }}</dd>
                <dt>Plate no.</dt><dd>{{ $jobOrder->motorcycle->plate_number }}</dd>
                <dt>Odometer</dt><dd>{{ number_format($jobOrder->odometer_at_service) }} km</dd>
                <dt>Mechanic</dt><dd>{{ $jobOrder->mechanic?->name ?? '-' }}</dd>
            </dl>
        </div>

        @if ($jobOrder->complaint)
            <h2>Complaint / notes</h2>
            <p style="margin: 0;">{{ $jobOrder->complaint }}</p>
        @endif

        <h2>Services done</h2>
        <p style="margin: 0;">{{ $jobOrder->serviceTypes->pluck('name')->join(', ') ?: '-' }}</p>

        <h2>Charges</h2>
        <table>
            <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @foreach ($jobOrder->partLines as $line)
                <tr>
                    <td>{{ $line->part->name }}</td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">&#8369;{{ number_format($line->unit_price, 2) }}</td>
                    <td class="num">&#8369;{{ number_format($line->lineTotal(), 2) }}</td>
                </tr>
            @endforeach
            <tr>
                <td>Labor</td><td class="num"></td><td class="num"></td>
                <td class="num">&#8369;{{ number_format($jobOrder->labor_cost, 2) }}</td>
            </tr>
            </tbody>
            <tfoot>
            <tr class="total"><td colspan="3">Total</td><td class="num">&#8369;{{ number_format($jobOrder->grandTotal(), 2) }}</td></tr>
            <tr><td colspan="3">Amount paid</td><td class="num">&#8369;{{ number_format($jobOrder->amount_paid, 2) }}</td></tr>
            <tr><td colspan="3"><strong>Balance</strong></td><td class="num"><strong>&#8369;{{ number_format($jobOrder->balance(), 2) }}</strong></td></tr>
            <tr><td colspan="4" class="right" style="padding-top: .6rem;">
                <span class="stamp {{ $jobOrder->paymentStatus() }}">{{ $jobOrder->paymentStatus() }}</span>
            </td></tr>
            </tfoot>
        </table>

        @if (count($nextDue) > 0)
            <h2>Your next service</h2>
            <table>
                <thead><tr><th>Service</th><th>Due around</th><th>Or at</th></tr></thead>
                <tbody>
                @foreach ($nextDue as $row)
                    <tr>
                        <td>{{ $row['service'] }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($row['next_due'])->format('M d, Y') }}</td>
                        <td>{{ number_format($row['due_odometer']) }} km</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="muted" style="font-size: .8rem;">Estimated from the manufacturer's interval and how much you ride. Whichever comes first.</p>
        @endif

        <div class="sign">
            <div>Received by (customer)</div>
            <div>Released by</div>
        </div>
    </div>
</body>
</html>
