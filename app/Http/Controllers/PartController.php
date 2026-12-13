<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartController extends Controller
{
    /**
     * stock_qty is only accepted when a part is NEW (the opening stock).
     * When editing, the stock is left alone: otherwise an admin saving an old
     * form could overwrite parts that were used in job orders in the meantime.
     * Deliveries and corrections go through stockIn() instead.
     */
    private function rules(?Part $part = null): array
    {
        $rules = [
            'part_code' => ['required', 'string', 'max:30', Rule::unique('parts', 'part_code')->ignore($part?->id)],
            'name' => ['required', 'string', 'max:120'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];

        if ($part === null) {
            $rules['stock_qty'] = ['required', 'integer', 'min:0', 'max:1000000'];
        }

        return $rules;
    }

    /** Everybody who is logged in can look at the inventory. */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $lowOnly = $request->boolean('low');

        $parts = Part::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'ilike', "%{$search}%")
                        ->orWhere('part_code', 'ilike', "%{$search}%");
                });
            })
            ->when($lowOnly, fn ($query) => $query->lowStock())
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('parts.index', compact('parts', 'search', 'lowOnly'));
    }

    /** One part and its stock history. Everybody who is logged in can look. */
    public function show(Part $part)
    {
        return view('parts.show', [
            'part' => $part,
            'movements' => $part->movements()->with(['jobOrder', 'user'])->paginate(15),
        ]);
    }

    // The methods below are admin only (see routes/web.php).

    public function create()
    {
        return view('parts.create', ['part' => new Part(['stock_qty' => 0, 'reorder_level' => 5])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());

        DB::transaction(function () use ($data, $request) {
            $part = Part::create($data);

            // The opening stock is the first line of the part's history.
            if ($part->stock_qty > 0) {
                StockMovement::create([
                    'part_id' => $part->id,
                    'user_id' => $request->user()->id,
                    'type' => 'in',
                    'quantity' => $part->stock_qty,
                    'stock_after' => $part->stock_qty,
                    'note' => 'Opening stock',
                ]);
            }
        });

        return redirect()->route('parts.index')->with('status', 'Part added to the inventory.');
    }

    public function edit(Part $part)
    {
        return view('parts.edit', compact('part'));
    }

    public function update(Request $request, Part $part): RedirectResponse
    {
        $part->update($request->validate($this->rules($part)));

        return redirect()->route('parts.index')->with('status', 'Part updated.');
    }

    /**
     * Stock in (a delivery from the supplier) or an adjustment (a count
     * correction, a damaged item). The change is relative (+5 or -2), so it
     * never overwrites parts that were used in job orders at the same time.
     */
    public function stockIn(Request $request, Part $part): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['in', 'adjust'])],
            'quantity' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($data['type'] === 'in' && $data['quantity'] < 0) {
            return back()->withInput()->withErrors(['quantity' => 'A delivery must be a positive number. Use Adjustment to subtract.']);
        }

        $error = DB::transaction(function () use ($data, $part, $request) {
            // Lock the row so a job order cannot change it between our read and our write.
            $locked = Part::whereKey($part->id)->lockForUpdate()->first();
            $newStock = $locked->stock_qty + $data['quantity'];

            if ($newStock < 0) {
                return "Only {$locked->stock_qty} in stock. You cannot remove more than that.";
            }

            $locked->update(['stock_qty' => $newStock]);

            StockMovement::create([
                'part_id' => $part->id,
                'user_id' => $request->user()->id,
                'type' => $data['type'],
                'quantity' => $data['quantity'],
                'stock_after' => $newStock,
                'note' => $data['note'] ?? null,
            ]);

            return null;
        });

        if ($error) {
            return back()->withInput()->withErrors(['quantity' => $error]);
        }

        $sign = $data['quantity'] > 0 ? '+' : '';

        return redirect()->route('parts.show', $part)->with('status', "Stock updated ({$sign}{$data['quantity']}).");
    }

    public function destroy(Part $part): RedirectResponse
    {
        if ($part->jobOrderParts()->exists()) {
            return back()->with('error', 'This part was used in job orders, so it cannot be deleted.');
        }

        $part->delete();

        return redirect()->route('parts.index')->with('status', 'Part deleted.');
    }
}
