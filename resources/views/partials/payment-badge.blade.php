{{-- Paid / Partial / Unpaid. Pass $jobOrder, or $status when the total is already known. --}}
@php($status = $status ?? $jobOrder->paymentStatus())
<span class="badge badge-pay-{{ $status }}">{{ ucfirst($status) }}</span>
