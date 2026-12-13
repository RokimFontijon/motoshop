<?php

namespace App\Http\Controllers;

use App\Models\ServiceReminderContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Records that the shop called or texted a customer about a service that is due. */
class ReminderContactController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'motorcycle_id' => ['required', 'integer', 'exists:motorcycles,id'],
            'service_type_id' => ['required', 'integer', 'exists:service_types,id'],
            'method' => ['required', Rule::in(array_keys(ServiceReminderContact::METHODS))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        ServiceReminderContact::create($data + [
            'user_id' => $request->user()->id,
            'contacted_at' => now(),
        ]);

        return back()->with('status', 'Follow-up recorded.');
    }
}
