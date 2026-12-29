@extends('layouts.app')

@section('title', 'Choose new password')

@section('content')
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-12">
        <a href="/" class="text-2xl font-bold text-slate-900">StockPilot</a>
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-900">Choose a new password</h1>
            @if ($errors->any())
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}" />
                <label class="block text-sm font-medium text-slate-700"
                    >Email<input
                        type="email"
                        name="email"
                        value="{{ old('email', $email) }}"
                        required
                        autocomplete="email"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="block text-sm font-medium text-slate-700"
                    >New password<input
                        type="password"
                        name="password"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <label class="block text-sm font-medium text-slate-700"
                    >Confirm new password<input
                        type="password"
                        name="password_confirmation"
                        required
                        autocomplete="new-password"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <p class="text-xs text-slate-500">
                    Use at least 12 characters with uppercase, lowercase, numbers, and symbols.
                </p>
                <button class="w-full rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white">
                    Reset password
                </button>
            </form>
        </div>
    </div>
@endsection
