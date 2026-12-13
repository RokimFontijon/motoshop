@extends('layouts.app')
@section('title', 'New customer')

@section('content')
    <div class="page-head"><h1>New customer</h1></div>

    <div class="card">
        <form method="POST" action="{{ route('customers.store') }}">
            @csrf
            @if (request('then') === 'job-order')
                {{-- Came from "New job order": after saving, continue to the motorcycle. --}}
                <input type="hidden" name="then" value="job-order">
                <p class="note">Step 1 of 2: the customer. Next you will add their motorcycle, then go back to the job order.</p>
            @endif
            @include('customers._form')
            <div class="form-actions">
                <button type="submit" class="btn">Save customer</button>
                <a class="btn btn-outline" href="{{ request('then') === 'job-order' ? route('job-orders.create') : route('customers.index') }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection