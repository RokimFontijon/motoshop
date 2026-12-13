@extends('layouts.app')
@section('title', $part->name)

@section('content')
    @php($isAdmin = auth()->user()->isAdmin())

    <div class="page-head">
        <div>
            <h1>{{ $part->name }}</h1>
            <p class="sub">{{ $part->part_code }} &middot; &#8369;{{ number_format($part->unit_price, 2) }} each</p>
        </div>
        <div class="actions">
            <a class="btn btn-outline" href="{{ route('parts.index') }}">All parts</a>
            @if ($isAdmin)
                <a class="btn btn-outline" href="{{ route('parts.edit', $part) }}">Edit</a>
            @endif
        </div>
    </div>

    <div class="grid two">
        <div class="card">
            <h2>Stock</h2>
            <dl class="details">
                <dt>On hand</dt>
                <dd>
                    @if ($part->isLowStock())
                        <span class="badge badge-bad">{{ $part->stock_qty }} low</span>
                    @else
                        <strong>{{ $part->stock_qty }}</strong>
                    @endif
                </dd>
                <dt>Reorder at</dt><dd>{{ $part->reorder_level }}</dd>
            </dl>
        </div>

        @if ($isAdmin)
            <div class="card">
                <h2>Stock in / Adjust</h2>
                <form method="POST" action="{{ route('parts.stock-in', $part) }}" class="stack">
                    @csrf
                    <div class="form-grid">
                        <div>
                            <label for="type">Type</label>
                            <select id="type" name="type">
                                <option value="in" @selected(old('type') === 'in')>Stock in (delivery)</option>
                                <option value="adjust" @selected(old('type') === 'adjust')>Adjustment (+ or -)</option>
                            </select>
                        </div>
                        <div>
                            <label for="quantity">Quantity</label>
                            <input type="number" id="quantity" name="quantity" value="{{ old('quantity') }}" required
                                   @class(['invalid' => $errors->has('quantity')])>
                            @error('quantity') <span class="field-error">{{ $message }}</span> @enderror
                        </div>
                        <div class="full">
                            <label for="note">Note <span class="hint">(optional, e.g. supplier or reason)</span></label>
                            <input type="text" id="note" name="note" maxlength="255" value="{{ old('note') }}">
                        </div>
                    </div>
                    <div><button type="submit" class="btn">Save</button></div>
                </form>
                <p class="hint" style="margin-bottom: 0;">Use a negative number with Adjustment for damaged or missing items.</p>
            </div>
        @endif
    </div>

    <div class="card" style="margin-top: 1.25rem;">
        <h2>Stock history <span class="hint">every change, newest first</span></h2>
        @if ($movements->isEmpty())
            <p class="empty">No stock movements yet.</p>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr><th>Date</th><th>Type</th><th class="num">Change</th><th class="num">Stock after</th><th>Job order</th><th>By</th><th>Note</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement->created_at->format('M d, Y g:i A') }}</td>
                            <td><span class="badge badge-{{ $movement->quantity > 0 ? 'ok' : 'due_soon' }}">{{ $movement->label() }}</span></td>
                            <td class="num">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</td>
                            <td class="num">{{ $movement->stock_after }}</td>
                            <td>
                                @if ($movement->jobOrder)
                                    <a href="{{ route('job-orders.show', $movement->jobOrder) }}">{{ $movement->jobOrder->job_number }}</a>
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $movement->user?->name ?? '-' }}</td>
                            <td class="small">{{ $movement->note ?: '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $movements->links('partials.pagination') }}
        @endif
    </div>
@endsection
