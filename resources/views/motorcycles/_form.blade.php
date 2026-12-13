{{-- Shared by create and edit. Needs $motorcycle, $customers and $models. --}}
<div class="form-grid">
    <div>
        <label for="customer_id">Owner</label>
        <select id="customer_id" name="customer_id" required onchange="toggleNewCustomer(this.value)"
                @class(['invalid' => $errors->has('customer_id')])>
            <option value="">Choose a customer</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected(old('customer_id', $motorcycle->customer_id) == $customer->id)>
                    {{ $customer->full_name }}
                </option>
            @endforeach
            <option value="new" @selected(old('customer_id') === 'new')>+ New customer (type the name below)</option>
        </select>
        @error('customer_id') <span class="field-error">{{ $message }}</span> @enderror

        {{-- Shown only when "+ New customer" is chosen. The customer is saved together with the motorcycle. --}}
        <div id="new-customer-fields" class="new-customer" @if (old('customer_id') !== 'new') hidden @endif>
            <label for="new_customer_name">New customer's full name</label>
            <input type="text" id="new_customer_name" name="new_customer_name" maxlength="120"
                   value="{{ old('new_customer_name') }}" @class(['invalid' => $errors->has('new_customer_name')])>
            @error('new_customer_name') <span class="field-error">{{ $message }}</span> @enderror

            <label for="new_customer_phone" style="margin-top: .5rem;">Phone <span class="hint">(optional)</span></label>
            <input type="text" id="new_customer_phone" name="new_customer_phone" maxlength="30"
                   value="{{ old('new_customer_phone') }}" placeholder="0917 000 0000">
            @error('new_customer_phone') <span class="field-error">{{ $message }}</span> @enderror
        </div>
    </div>
    <div>
        <label for="motorcycle_model_id">Model</label>
        <select id="motorcycle_model_id" name="motorcycle_model_id" required onchange="toggleNewModel(this.value)"
                @class(['invalid' => $errors->has('motorcycle_model_id')])>
            <option value="">Choose a model</option>
            @foreach ($models as $model)
                <option value="{{ $model->id }}" @selected(old('motorcycle_model_id', $motorcycle->motorcycle_model_id) == $model->id)>
                    {{ $model->label() }}
                </option>
            @endforeach
            <option value="new" @selected(old('motorcycle_model_id') === 'new')>+ New model (not in the list)</option>
        </select>
        @error('motorcycle_model_id') <span class="field-error">{{ $message }}</span> @enderror

        {{-- Shown only when "+ New model" is chosen. --}}
        <div id="new-model-fields" class="new-customer" @if (old('motorcycle_model_id') !== 'new') hidden @endif>
            <div class="form-grid">
                <div>
                    <label for="new_model_brand">Brand</label>
                    <input type="text" id="new_model_brand" name="new_model_brand" maxlength="50" list="brand-list"
                           placeholder="e.g. Kawasaki" value="{{ old('new_model_brand') }}" @class(['invalid' => $errors->has('new_model_brand')])>
                    <datalist id="brand-list">
                        @foreach ($models->pluck('brand')->unique() as $brand)
                            <option value="{{ $brand }}">
                        @endforeach
                    </datalist>
                    @error('new_model_brand') <span class="field-error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="new_model_name">Model name</label>
                    <input type="text" id="new_model_name" name="new_model_name" maxlength="80"
                           placeholder="e.g. Barako 175" value="{{ old('new_model_name') }}" @class(['invalid' => $errors->has('new_model_name')])>
                    @error('new_model_name') <span class="field-error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="new_model_type">Type</label>
                    <select id="new_model_type" name="new_model_type" @class(['invalid' => $errors->has('new_model_type')])>
                        <option value="">Choose</option>
                        <option value="scooter" @selected(old('new_model_type') === 'scooter')>Scooter (automatic)</option>
                        <option value="manual" @selected(old('new_model_type') === 'manual')>Manual / underbone</option>
                    </select>
                    @error('new_model_type') <span class="field-error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="new_model_cc">Engine cc <span class="hint">(optional)</span></label>
                    <input type="number" id="new_model_cc" name="new_model_cc" min="50" max="2000"
                           value="{{ old('new_model_cc') }}" @class(['invalid' => $errors->has('new_model_cc')])>
                    @error('new_model_cc') <span class="field-error">{{ $message }}</span> @enderror
                </div>
            </div>
            <span class="hint">The type decides the service intervals (for example, manual bikes also need chain cleaning).</span>
        </div>
    </div>
    <div>
        <label for="plate_number">Plate number</label>
        <input type="text" id="plate_number" name="plate_number" value="{{ old('plate_number', $motorcycle->plate_number) }}"
               maxlength="15" required style="text-transform: uppercase;" @class(['invalid' => $errors->has('plate_number')])>
        @error('plate_number') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="current_odometer">Current odometer (km)</label>
        <input type="number" id="current_odometer" name="current_odometer" min="0" max="999999"
               value="{{ old('current_odometer', $motorcycle->current_odometer ?? 0) }}" required
               @class(['invalid' => $errors->has('current_odometer')])>
        @error('current_odometer') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="year">Year <span class="hint">(optional)</span></label>
        <input type="number" id="year" name="year" min="1980" max="2100" value="{{ old('year', $motorcycle->year) }}"
               @class(['invalid' => $errors->has('year')])>
        @error('year') <span class="field-error">{{ $message }}</span> @enderror
    </div>
    <div>
        <label for="color">Color <span class="hint">(optional)</span></label>
        <input type="text" id="color" name="color" value="{{ old('color', $motorcycle->color) }}" maxlength="30"
               @class(['invalid' => $errors->has('color')])>
        @error('color') <span class="field-error">{{ $message }}</span> @enderror
    </div>
</div>

<script>
    // Shows the "new customer" boxes only when "+ New customer" is chosen in the Owner list.
    function toggleNewCustomer(value) {
        const box = document.getElementById('new-customer-fields');
        box.hidden = value !== 'new';
        document.getElementById('new_customer_name').required = value === 'new';
        if (value === 'new') document.getElementById('new_customer_name').focus();
    }

    // Shows the "new model" boxes only when "+ New model" is chosen in the Model list.
    function toggleNewModel(value) {
        const isNew = value === 'new';
        document.getElementById('new-model-fields').hidden = ! isNew;
        for (const id of ['new_model_brand', 'new_model_name', 'new_model_type']) {
            document.getElementById(id).required = isNew;
        }
        if (isNew) document.getElementById('new_model_brand').focus();
    }
</script>