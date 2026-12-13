{{-- Shared by create and edit. Needs $jobOrder, $selectedServices and the lists from JobOrderController::formData(). --}}
@php($isAdmin = auth()->user()->isAdmin())
<div class="form-grid">
    <div class="full">
        <label for="motorcycle_id">Motorcycle <span class="hint">(plate &middot; model &middot; owner)</span></label>
        <input type="search" id="motorcycle_search" placeholder="Type a plate number or owner's name to find it faster"
               oninput="filterMotorcycles(this.value)" style="margin-bottom: .4rem;">
        <select id="motorcycle_id" name="motorcycle_id" required @class(['invalid' => $errors->has('motorcycle_id')])>
            <option value="">Choose a motorcycle</option>
            @foreach ($motorcycles as $motorcycle)
                <option value="{{ $motorcycle->id }}" @selected(old('motorcycle_id', $jobOrder->motorcycle_id) == $motorcycle->id)>
                    {{ $motorcycle->plate_number }} &middot; {{ $motorcycle->motorcycleModel->label() }} &middot; {{ $motorcycle->customer->full_name }}
                </option>
            @endforeach
        </select>
        @error('motorcycle_id') <span class="field-error">{{ $message }}</span> @enderror
        @unless ($jobOrder->exists)
            <span class="hint">
                Not in the list?
                <a href="{{ route('customers.create', ['then' => 'job-order']) }}">+ New customer</a>
                (a first-time customer) or
                <a href="{{ route('motorcycles.create', ['then' => 'job-order']) }}">+ Add a motorcycle</a>
                to a customer who is already registered. You will come back here after saving.
            </span>
        @endunless
    </div>

    <div>
        <label for="service_date">Service date</label>
        <input type="date" id="service_date" name="service_date" max="{{ now()->toDateString() }}"
               value="{{ old('service_date', $jobOrder->service_date?->format('Y-m-d')) }}" required
               @class(['invalid' => $errors->has('service_date')])>
        @error('service_date') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="odometer_at_service">Odometer now (km)</label>
        <input type="number" id="odometer_at_service" name="odometer_at_service" min="0" max="999999"
               value="{{ old('odometer_at_service', $jobOrder->odometer_at_service) }}" required
               @class(['invalid' => $errors->has('odometer_at_service')])>
        <span class="hint">Read it from the motorcycle. The due dates are computed from this number.</span>
        @error('odometer_at_service') <span class="field-error">{{ $message }}</span> @enderror
    </div>

    @if ($jobOrder->exists)
    <div>
        <label for="status">Status</label>
        <select id="status" name="status" required @class(['invalid' => $errors->has('status')])>
            @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected(old('status', $jobOrder->status) === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <span class="hint">Only completed or released work is used for service estimates.</span>
        @error('status') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="labor_cost">Labor cost (&#8369;)</label>
        <input type="number" id="labor_cost" name="labor_cost" min="0" step="0.01"
               value="{{ old('labor_cost', $jobOrder->labor_cost ?? 0) }}" required
               @class(['invalid' => $errors->has('labor_cost')])>
        @error('labor_cost') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="amount_paid">Amount paid (&#8369;)</label>
        <input type="number" id="amount_paid" name="amount_paid" min="0" step="0.01"
               value="{{ old('amount_paid', $jobOrder->amount_paid ?? 0) }}"
               @class(['invalid' => $errors->has('amount_paid')])>
        <span class="hint">A job order can be <strong>released</strong> only when fully paid.</span>
        @error('amount_paid') <span class="field-error">{{ $message }}</span> @enderror
    </div>

    {{-- The bill: parts already used + labor. Updates live while typing the labor and the payment. --}}
    <div class="full bill" id="bill" data-parts-total="{{ $jobOrder->partsTotal() }}">
        <h3>Bill summary</h3>
        <table class="table">
            <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">Amount</th></tr></thead>
            <tbody>
            @forelse ($jobOrder->partLines as $line)
                <tr>
                    <td>{{ $line->part->name }}</td>
                    <td class="num">{{ $line->quantity }}</td>
                    <td class="num">&#8369;{{ number_format($line->unit_price, 2) }}</td>
                    <td class="num">&#8369;{{ number_format($line->lineTotal(), 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="small">No parts used yet. Add parts on the job order page.</td></tr>
            @endforelse
            </tbody>
            <tfoot>
            <tr><td colspan="3">Parts total</td><td class="num">&#8369;{{ number_format($jobOrder->partsTotal(), 2) }}</td></tr>
            <tr><td colspan="3">Labor</td><td class="num" id="bill-labor"></td></tr>
            <tr class="bill-total"><td colspan="3">Grand total</td><td class="num" id="bill-total"></td></tr>
            <tr><td colspan="3">Paid</td><td class="num" id="bill-paid"></td></tr>
            <tr class="bill-total"><td colspan="3">Balance <span id="bill-status" class="badge"></span></td><td class="num" id="bill-balance"></td></tr>
            </tfoot>
        </table>
        <button type="button" class="btn btn-outline btn-sm" onclick="payInFull()">Paid in full</button>
        <span class="hint">Fills in the amount paid with the grand total.</span>
    </div>
    @endif

    @if ($isAdmin)
        <div class="full">
            <label for="mechanic_id">Assigned mechanic</label>
            <select id="mechanic_id" name="mechanic_id" @class(['invalid' => $errors->has('mechanic_id')])>
                <option value="">Not assigned</option>
                @foreach ($mechanics as $mechanic)
                    <option value="{{ $mechanic->id }}" @selected(old('mechanic_id', $jobOrder->mechanic_id) == $mechanic->id)>
                        {{ $mechanic->name }} ({{ $mechanic->role->name }})
                    </option>
                @endforeach
            </select>
            @error('mechanic_id') <span class="field-error">{{ $message }}</span> @enderror
        </div>
    @endif

    <div class="full">
        <label for="complaint">Customer complaint / notes <span class="hint">(optional)</span></label>
        <textarea id="complaint" name="complaint" maxlength="1000" @class(['invalid' => $errors->has('complaint')])>{{ old('complaint', $jobOrder->complaint) }}</textarea>
        @error('complaint') <span class="field-error">{{ $message }}</span> @enderror
    </div>

    @if ($jobOrder->exists)
    <div class="full">
        <label>Services done</label>
        <div class="checks">
            @foreach ($serviceTypes as $serviceType)
                <label>
                    <input type="checkbox" name="service_type_ids[]" value="{{ $serviceType->id }}"
                           @checked(in_array($serviceType->id, array_map('intval', old('service_type_ids', $selectedServices))))>
                    {{ $serviceType->name }}
                </label>
            @endforeach
        </div>
        <span class="hint">Tick every service that was performed. The next due date of each one is estimated from this.</span>
        @error('service_type_ids') <span class="field-error">{{ $message }}</span> @enderror
        
        <label for="other_services" style="margin-top: .75rem;">Other work done <span class="hint">(not in the list above)</span></label>
        <input type="text" id="other_services" name="other_services" maxlength="255" value="{{ old('other_services') }}"
               placeholder="e.g. Battery Replacement, Carburetor Cleaning" @class(['invalid' => $errors->has('other_services')])>
        <span class="hint">Separate with commas. Each one is added to the list above, so next time you can just tick it.</span>
        @error('other_services') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    @else
        <div class="full">
            <p class="note" style="margin: 0;">
                This is the <strong>intake</strong>: just record the motorcycle, the odometer and the customer's complaint.
                The services done, parts, labor and payment are added later on this job order, when the work is done.
            </p>
        </div>
    @endif
</div>

<script>
    // Bill summary on the edit page: grand total = parts total + labor, balance = total - paid.
    const peso = n => '\u20B1' + n.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    function billTotal() {
        const parts = parseFloat(document.getElementById('bill').dataset.partsTotal) || 0;
        const labor = parseFloat(document.getElementById('labor_cost').value) || 0;
        return Math.round((parts + labor) * 100) / 100;
    }
    function updateBill() {
        if (! document.getElementById('bill')) return;   // the create page has no bill
        const labor = parseFloat(document.getElementById('labor_cost').value) || 0;
        const paid = parseFloat(document.getElementById('amount_paid').value) || 0;
        const total = billTotal();
        const balance = Math.max(0, total - paid);
        document.getElementById('bill-labor').textContent = peso(labor);
        document.getElementById('bill-total').textContent = peso(total);
        document.getElementById('bill-paid').textContent = peso(paid);
        document.getElementById('bill-balance').textContent = peso(balance);
        const status = paid >= total ? 'paid' : (paid > 0 ? 'partial' : 'unpaid');
        const badge = document.getElementById('bill-status');
        badge.className = 'badge badge-pay-' + status;
        badge.textContent = status.charAt(0).toUpperCase() + status.slice(1);
    }
    function payInFull() {
        document.getElementById('amount_paid').value = billTotal().toFixed(2);
        updateBill();
    }
    if (document.getElementById('bill')) {
        document.getElementById('labor_cost').addEventListener('input', updateBill);
        document.getElementById('amount_paid').addEventListener('input', updateBill);
        updateBill();
    }

    // Hides the motorcycles that do not match what was typed (plate, model or owner).
    function filterMotorcycles(text) {
        const words = text.toLowerCase().trim();
        for (const option of document.getElementById('motorcycle_id').options) {
            if (option.value === '') continue;
            option.hidden = words !== '' && ! option.text.toLowerCase().includes(words);
        }
    }
</script>