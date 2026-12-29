@extends('layouts.platform')

@section('title', 'Edit subscription plan')

@section('content')
    <div class="mx-auto px-5 py-10">
        <a href="{{ route('platform.plans.index') }}" class="text-sm font-medium text-blue-600">← Back to plans</a>
        <h1 class="mt-3 text-2xl font-bold text-slate-900">Edit subscription plan</h1>
        <form method="POST" action="{{ route('platform.plans.update', $plan) }}" class="mt-6">
            @csrf
            @method('PUT')
            @include('platform.plans.form', ['plan' => $plan])
        </form>
    </div>
@endsection
