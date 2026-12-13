{{-- Service reminder table. Needs $rows (from ServiceDueReport). Optional $compact hides the motorcycle columns.
     The Follow-up column records that the customer was called / texted, and has a ready-to-copy SMS. --}}
@php($compact = $compact ?? false)

@if (count($rows) === 0)
    <p class="empty">Nothing to show.</p>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                @unless ($compact)
                    <th>Motorcycle</th>
                    <th>Customer</th>
                @endunless
                <th>Service</th>
                <th>Next due</th>
                <th>When</th>
                <th>Based on</th>
                <th>Status</th>
                <th>Follow-up</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($rows as $row)
                <tr>
                    @unless ($compact)
                        <td>
                            <a href="{{ route('motorcycles.show', $row['motorcycle']) }}"><strong>{{ $row['motorcycle']->plate_number }}</strong></a><br>
                            <span class="small">{{ $row['motorcycle']->motorcycleModel->label() }}</span>
                        </td>
                        <td>
                            {{ $row['motorcycle']->customer->full_name }}<br>
                            <span class="small">{{ $row['motorcycle']->customer->phone }}</span>
                        </td>
                    @endunless
                    <td>{{ $row['service'] }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($row['next_due'])->format('M d, Y') }}</td>
                    <td>
                        @if ($row['days_left'] < 0)
                            {{ abs($row['days_left']) }} {{ \Illuminate\Support\Str::plural('day', abs($row['days_left'])) }} overdue
                        @elseif ($row['days_left'] === 0)
                            today
                        @else
                            in {{ $row['days_left'] }} {{ \Illuminate\Support\Str::plural('day', $row['days_left']) }}
                        @endif
                    </td>
                    <td class="small" title="Average use: {{ number_format($row['km_per_day'], 1) }} km/day ({{ $row['usage_source'] === 'history' ? 'from service history' : 'default, not enough history yet' }})">
                        @if ($row['basis'] === 'mileage')
                            Mileage: reaches {{ number_format($row['due_odometer']) }} km
                        @else
                            Time limit
                        @endif
                    </td>
                    <td>
                        <span class="badge badge-{{ $row['status'] }}">
                            {{ ['overdue' => 'Overdue', 'due_soon' => 'Due soon', 'ok' => 'OK'][$row['status']] }}
                        </span>
                    </td>
                    <td>
                        @if ($row['status'] === 'ok')
                            <span class="small">-</span>
                        @else
                            @php($customer = $row['motorcycle']->customer)
                            @php($sms = 'Hi '.\Illuminate\Support\Str::before($customer->full_name, ' ').'! This is '.config('app.name').'. Your '
                                .$row['motorcycle']->motorcycleModel->label().' ('.$row['motorcycle']->plate_number.') is due for '
                                .$row['service'].' around '.\Illuminate\Support\Carbon::parse($row['next_due'])->format('M d').'. '
                                .'Please call or text us to book. Thank you!')
                            <div class="followup">
                                @if ($row['last_contact'])
                                    <span class="contacted">
                                        &#10003; {{ \App\Models\ServiceReminderContact::METHODS[$row['last_contact']->method] }} {{ $row['last_contact']->contacted_at->format('M d') }}{{ $row['last_contact']->user ? ' · '.$row['last_contact']->user->name : '' }}
                                    </span>
                                @endif
                                <form method="POST" action="{{ route('reminders.contacts.store') }}">
                                    @csrf
                                    <input type="hidden" name="motorcycle_id" value="{{ $row['motorcycle']->id }}">
                                    <input type="hidden" name="service_type_id" value="{{ $row['service_type_id'] }}">
                                    <select name="method" aria-label="How the customer was contacted">
                                        @foreach (\App\Models\ServiceReminderContact::METHODS as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-outline btn-sm">Mark contacted</button>
                                </form>
                                <button type="button" class="btn btn-outline btn-sm" data-sms="{{ $sms }}" onclick="copySms(this)"
                                        title="{{ $sms }}">Copy SMS</button>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@once
    <script>
        // Copies the reminder text so it can be pasted into an SMS or Messenger.
        function copySms(button) {
            const text = button.dataset.sms;
            const done = () => { button.textContent = 'Copied!'; setTimeout(() => button.textContent = 'Copy SMS', 1500); };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done);
            } else {
                const box = document.createElement('textarea');
                box.value = text;
                document.body.appendChild(box);
                box.select();
                document.execCommand('copy');
                box.remove();
                done();
            }
        }
    </script>
@endonce
