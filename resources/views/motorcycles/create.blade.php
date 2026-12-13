@extends('layouts.app')
@section('title', 'New motorcycle')

@section('content')
    <div class="page-head"><h1>New motorcycle</h1></div>

    <div class="card">
        <form method="POST" action="{{ route('motorcycles.store') }}">
            @csrf
            @if (request('then') === 'job-order')
                {{-- Came from "New job order": after saving, go back to it with this motorcycle selected. --}}
                <input type="hidden" name="then" value="job-order">
                <p class="note">After saving, you will go back to the new job order with this motorcycle already selected.</p>
            @endif
            @include('motorcycles._form')
            <div class="form-actions">
                <button type="submit" class="btn">Save motorcycle</button>
                <a class="btn btn-outline" href="{{ request('then') === 'job-order' ? route('job-orders.create') : route('motorcycles.index') }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection