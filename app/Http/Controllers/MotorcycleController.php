<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Motorcycle;
use App\Models\MotorcycleModel;
use App\Services\ServiceDueReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MotorcycleController extends Controller
{
    private function rules(?Motorcycle $motorcycle = null): array
    {
        return [
            'customer_id' => ['required', 'exists:customers,id'],
            'motorcycle_model_id' => ['required', 'exists:motorcycle_models,id'],
            'plate_number' => [
                'required', 'string', 'max:15',
                // The plate must be unique, but a motorcycle may keep its own plate when edited.
                Rule::unique('motorcycles', 'plate_number')->ignore($motorcycle?->id),
            ],
            'year' => ['nullable', 'integer', 'between:1980,2100'],
            'color' => ['nullable', 'string', 'max:30'],
            'current_odometer' => ['required', 'integer', 'min:0', 'max:999999'],
        ];
    }

    /**
     * Validates the form. The Owner and Model dropdowns each have a "+ New ..."
     * option (value "new"): then the typed details are required instead, and the
     * new customer / model is created in the same transaction as the motorcycle.
     */
    private function validated(Request $request, ?Motorcycle $motorcycle = null): array
    {
        $rules = $this->rules($motorcycle);

        if ($request->input('customer_id') === 'new') {
            unset($rules['customer_id']);
            $rules['new_customer_name'] = ['required', 'string', 'max:120'];
            $rules['new_customer_phone'] = ['nullable', 'string', 'max:30'];
        }

        // Same idea for the Model list: "+ New model" (value "new").
        if ($request->input('motorcycle_model_id') === 'new') {
            unset($rules['motorcycle_model_id']);
            $rules['new_model_brand'] = ['required', 'string', 'max:50'];
            $rules['new_model_name'] = [
                'required', 'string', 'max:80',
                // The same brand + model cannot be added twice (also a UNIQUE constraint in the database).
                Rule::unique('motorcycle_models', 'name')->where('brand', trim((string) $request->input('new_model_brand'))),
            ];
            $rules['new_model_cc'] = ['nullable', 'integer', 'between:50,2000'];
            $rules['new_model_type'] = ['required', Rule::in(['scooter', 'manual'])];
        }

        $data = $request->validate($rules, [
            'new_model_name.unique' => 'This model is already in the list. Choose it from the Model dropdown.',
        ], [
            'new_customer_name' => 'new customer name',
            'new_customer_phone' => 'phone',
            'new_model_brand' => 'brand',
            'new_model_name' => 'model name',
            'new_model_cc' => 'engine cc',
            'new_model_type' => 'type',
        ]);

        if (isset($data['new_model_name'])) {
            $model = MotorcycleModel::createWithDefaultIntervals([
                'brand' => trim($data['new_model_brand']),
                'name' => trim($data['new_model_name']),
                'engine_cc' => $data['new_model_cc'] ?? null,
            ], $data['new_model_type']);
            $data['motorcycle_model_id'] = $model->id;
            unset($data['new_model_brand'], $data['new_model_name'], $data['new_model_cc'], $data['new_model_type']);
        }

        if (isset($data['new_customer_name'])) {
            $customer = Customer::create([
                'full_name' => trim($data['new_customer_name']),
                'phone' => $data['new_customer_phone'] ?? null,
            ]);
            $data['customer_id'] = $customer->id;
            unset($data['new_customer_name'], $data['new_customer_phone']);
        }

        return $data;
    }

    /** Plates are saved in capital letters without extra spaces ("nbx 4821 " becomes "NBX 4821"). */
    private function cleanedInput(Request $request): void
    {
        $request->merge(['plate_number' => strtoupper(trim((string) $request->input('plate_number')))]);
    }

    private function formData(): array
    {
        return [
            'customers' => Customer::orderBy('full_name')->get(),
            'models' => MotorcycleModel::orderBy('brand')->orderBy('name')->get(),
        ];
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));

        $motorcycles = Motorcycle::query()
            ->with(['customer', 'motorcycleModel'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('plate_number', 'ilike', "%{$search}%")
                        ->orWhereHas('customer', fn ($q) => $q->where('full_name', 'ilike', "%{$search}%"))
                        ->orWhereHas('motorcycleModel', fn ($q) => $q->where('name', 'ilike', "%{$search}%")
                            ->orWhere('brand', 'ilike', "%{$search}%"));
                });
            })
            ->orderBy('plate_number')
            ->paginate(10)
            ->withQueryString();

        return view('motorcycles.index', compact('motorcycles', 'search'));
    }

    public function create(Request $request)
    {
        // /motorcycles/create?customer_id=3 pre-selects the owner.
        $motorcycle = new Motorcycle(['customer_id' => $request->query('customer_id')]);

        return view('motorcycles.create', ['motorcycle' => $motorcycle] + $this->formData());
    }

    public function store(Request $request): RedirectResponse
    {
        $this->cleanedInput($request);
        $motorcycle = DB::transaction(fn () => Motorcycle::create($this->validated($request)));

        // Started from "New job order": go back to it with this motorcycle already chosen.
        if ($request->input('then') === 'job-order') {
            return redirect()->route('job-orders.create', ['motorcycle_id' => $motorcycle->id])
                ->with('status', 'Motorcycle added. Now fill in the job order.');
        }

        return redirect()->route('motorcycles.show', $motorcycle)->with('status', 'Motorcycle added.');
    }

    public function show(Motorcycle $motorcycle, ServiceDueReport $report)
    {
        $motorcycle->load(['customer', 'motorcycleModel']);

        $history = $motorcycle->jobOrders()
            ->with(['serviceTypes', 'mechanic'])
            ->orderByDesc('service_date')
            ->orderByDesc('id')
            ->get();

        return view('motorcycles.show', [
            'motorcycle' => $motorcycle,
            'history' => $history,
            'dueRows' => $report->dueRows($motorcycle->id),
        ]);
    }

    public function edit(Motorcycle $motorcycle)
    {
        return view('motorcycles.edit', ['motorcycle' => $motorcycle] + $this->formData());
    }

    public function update(Request $request, Motorcycle $motorcycle): RedirectResponse
    {
        $this->cleanedInput($request);
        DB::transaction(fn () => $motorcycle->update($this->validated($request, $motorcycle)));

        return redirect()->route('motorcycles.show', $motorcycle)->with('status', 'Motorcycle updated.');
    }

    /** Admin only (see routes/web.php). */
    public function destroy(Motorcycle $motorcycle): RedirectResponse
    {
        if ($motorcycle->jobOrders()->exists()) {
            return back()->with('error', 'This motorcycle has job orders, so it cannot be deleted.');
        }

        $motorcycle->delete();

        return redirect()->route('motorcycles.index')->with('status', 'Motorcycle deleted.');
    }
}