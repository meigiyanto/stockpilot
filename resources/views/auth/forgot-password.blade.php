@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
    <div class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-12">
        <a href="/" class="text-2xl font-bold text-slate-900">StockPilot</a>
        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-900">Reset your password</h1>
            <p class="mt-2 text-sm text-slate-600">
                Enter your account email and we'll send you a password reset link.
            </p>
            @if (session('status'))
                <div class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>
            @endif
            <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
                @csrf
                <label class="block text-sm font-medium text-slate-700"
                    >Email<input
                        type="email"
                        name="email"
                        value="{{ old('email') }}"
                        required
                        autofocus
                        autocomplete="email"
                        class="mt-1 w-full rounded-lg border-slate-300 text-sm"
                /></label>
                <button class="w-full rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white">
                    Send reset link
                </button>
            </form>
            <p class="mt-5 text-center text-sm">
                <a href="{{ route('login') }}" class="font-medium text-blue-600">Back to sign in</a>
            </p>
        </div>
    </div>
@endsection
