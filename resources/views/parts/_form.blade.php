{{-- Shared by create and edit (admin only). Needs $part. --}}
<div class="form-grid">
    <div>
        <label for="part_code">Part code</label>
        <input type="text" id="part_code" name="part_code" value="{{ old('part_code', $part->part_code) }}"
               maxlength="30" required @class(['invalid' => $errors->has('part_code')])>
        @error('part_code') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="name">Name</label>
        <input type="text" id="name" name="name" value="{{ old('name', $part->name) }}"
               maxlength="120" required @class(['invalid' => $errors->has('name')])>
        @error('name') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="unit_price">Unit price (&#8369;)</label>
        <input type="number" id="unit_price" name="unit_price" min="0" step="0.01"
               value="{{ old('unit_price', $part->unit_price) }}" required @class(['invalid' => $errors->has('unit_price')])>
        <span class="hint">A price change does not change old job orders. They keep the price at that time.</span>
        @error('unit_price') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    @if ($part->exists)
        <div>
            <label>Stock on hand</label>
            <p style="margin: .35rem 0;"><strong>{{ $part->stock_qty }}</strong></p>
            <span class="hint">To record a delivery or correct the count, use
                <a href="{{ route('parts.show', $part) }}">Stock in / Adjust</a>. Every change is logged.</span>
        </div>
    @else
        <div>
            <label for="stock_qty">Opening stock</label>
            <input type="number" id="stock_qty" name="stock_qty" min="0"
                   value="{{ old('stock_qty', $part->stock_qty) }}" required @class(['invalid' => $errors->has('stock_qty')])>
            <span class="hint">How many you have right now. Later deliveries use Stock in.</span>
            @error('stock_qty') <span class="field-error">{{ $message }}</span> @enderror
        </div>
    @endif
    <div>
        <label for="reorder_level">Reorder level</label>
        <input type="number" id="reorder_level" name="reorder_level" min="0"
               value="{{ old('reorder_level', $part->reorder_level) }}" required @class(['invalid' => $errors->has('reorder_level')])>
        <span class="hint">A low-stock alert shows when the stock is at or below this number.</span>
        @error('reorder_level') <span class="field-error">{{ $message }}</span> @enderror
    </div>
</div>
