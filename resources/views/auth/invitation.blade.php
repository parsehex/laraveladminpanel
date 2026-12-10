<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Create Your Account - Admin Dashboard</title>

    @vite('resources/css/app.css')
    @include('layouts.partials.theme')
    <link rel="stylesheet" href="{{ asset('vendor/fontawesome-6.4.0/css/all.min.css') }}">
</head>
<body class="min-h-screen flex items-center justify-center px-4 py-10" style="background: radial-gradient(circle at 50% 0%, rgba(247, 200, 20, 0.16), transparent 24rem), linear-gradient(135deg, #172a49 0%, #213a61 48%, #0f203b 100%);">
    <div class="max-w-md w-full space-y-8">
        <div class="text-center text-white">
            <div class="ui-brand-mark h-20 w-20 rounded-3xl flex items-center justify-center mx-auto mb-6 font-extrabold text-3xl">B</div>
            <h1 class="text-4xl font-extrabold tracking-tight text-white">Ben's Appliances</h1>
        </div>

        <div class="bg-white rounded-lg shadow-md p-8">
            <div class="text-center mb-8">
                <h2 class="text-2xl font-extrabold text-gray-900">Create Your Account</h2>
                <p class="mt-2 text-sm text-gray-600">You've been invited to join. Choose your password to finish setting up.</p>
            </div>

            <form method="POST" action="{{ route('invitation.accept', $token) }}" class="space-y-5">
                @csrf

                <div>
                    <label for="name" class="block text-sm font-semibold text-gray-700 mb-2">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" value="{{ old('name', $invitation->name) }}" required maxlength="255" autocomplete="name"
                           class="w-full px-4 py-3 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 @error('name') border-red-500 @enderror">
                    @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="block text-sm font-semibold text-gray-700 mb-2">Email Address <span class="text-red-500">*</span></label>
                    @if ($invitation->email)
                        <input type="email" id="email" value="{{ $invitation->email }}" disabled
                               class="w-full px-4 py-3 border border-gray-300 rounded-md bg-gray-100 text-gray-600">
                    @else
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                               class="w-full px-4 py-3 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 @error('email') border-red-500 @enderror">
                    @endif
                    <p class="mt-1 text-xs text-gray-500">You'll use this to sign in.</p>
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-semibold text-gray-700 mb-2">Password <span class="text-red-500">*</span></label>
                    <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                           class="w-full px-4 py-3 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 @error('password') border-red-500 @enderror">
                    <p class="mt-1 text-xs text-gray-500">At least 8 characters.</p>
                    @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-sm font-semibold text-gray-700 mb-2">Confirm Password <span class="text-red-500">*</span></label>
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                           class="w-full px-4 py-3 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>

                <button type="submit"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-semibold py-3 px-4 rounded-md focus:outline-none focus:ring-4 focus:ring-blue-500/15 transition duration-150 ease-in-out">
                    <i class="fas fa-user-check mr-2"></i>Create Account
                </button>
            </form>
        </div>
    </div>
</body>
</html>
