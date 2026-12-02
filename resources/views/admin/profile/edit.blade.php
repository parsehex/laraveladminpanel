@extends('layouts.admin')

@section('title', 'Admin Profile')
@section('page-title', 'Profile')

@section('page-actions')
    <a href="{{ route('admin.profile.password.edit') }}" class="inline-flex items-center justify-center rounded-md bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">
        <i class="fas fa-lock mr-2"></i>Change Password
    </a>
@endsection

@section('content')
<div class="max-w-3xl mx-auto">
    <div class="bg-white rounded-lg shadow p-6">
        <form method="POST" action="{{ route('admin.profile.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
                <x-form.input name="name" label="Full Name" type="text" :value="$user->name" required="true" />

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                    <input type="email" value="{{ $user->email }}" disabled class="w-full px-3 py-2 border border-gray-300 rounded-md bg-gray-100 text-gray-600 shadow-sm">
                    <p class="mt-1 text-xs text-gray-500">Email address cannot be edited.</p>
                </div>
            </div>

            <div class="flex items-center justify-end space-x-3">
                <a href="{{ route(\App\Support\PanelRedirector::routeNameFor(auth()->user())) }}" class="bg-gray-500 hover:bg-gray-600 text-white px-4 py-2 rounded-md">Cancel</a>
                <x-form.button type="submit" variant="primary"><i class="fas fa-save mr-2"></i>Update Profile</x-form.button>
            </div>
        </form>
    </div>

    <div id="api-access" class="mt-6 bg-white rounded-lg shadow overflow-hidden">
        <div class="bg-slate-700 px-6 py-4">
            <h2 class="text-xl font-semibold text-white">API access</h2>
        </div>

        <div class="space-y-6 p-6">
            <p class="text-sm text-gray-600">
                An API token lets Claude Code (or another tool) look up trucks, inventory, models, parts and sales as you.
                It can see exactly what your account can see in the admin, and it is read-only for now.
            </p>

            @if (session('api_token'))
                @php
                    $settingsSnippet = json_encode(['env' => ['ADMIN_API_TOKEN' => session('api_token')]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                @endphp
                <div class="rounded-md border border-green-300 bg-green-50 p-4 space-y-3">
                    <p class="text-sm font-semibold text-green-900">
                        <i class="fas fa-key mr-1"></i>Your new token. Copy it now; it won't be shown again.
                    </p>
                    <div class="flex gap-2">
                        <input type="text" readonly value="{{ session('api_token') }}"
                               class="min-w-0 flex-1 rounded-md border border-green-300 bg-white px-3 py-2 font-mono text-sm text-gray-900"
                               onclick="this.select()">
                        <button type="button" data-copy-text="{{ session('api_token') }}"
                                class="inline-flex h-[38px] w-[42px] flex-shrink-0 items-center justify-center rounded-md bg-green-700 text-white hover:bg-green-800"
                                aria-label="Copy token" title="Copy token">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <p class="text-sm text-green-900">For Claude Code, add this to <code class="font-mono">~/.claude/settings.json</code> (merge with anything already there):</p>
                            <button type="button" data-copy-text="{{ $settingsSnippet }}"
                                    class="inline-flex items-center rounded-md px-2 py-1 text-xs font-semibold text-green-800 hover:bg-green-100"
                                    title="Copy settings">
                                <i class="fas fa-copy mr-1"></i>Copy
                            </button>
                        </div>
                        <pre class="overflow-x-auto rounded-md bg-slate-900 p-3 text-xs text-slate-100">{{ $settingsSnippet }}</pre>
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.profile.api-tokens.store') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <div class="min-w-0 flex-1">
                    <label for="token-name" class="mb-1 block text-sm font-medium text-gray-700">New token name</label>
                    <input id="token-name" type="text" name="token_name" value="{{ old('token_name') }}" required maxlength="100"
                           placeholder="e.g. Claude Code on my laptop"
                           class="w-full rounded-md border border-gray-300 px-3 py-2">
                    @error('token_name')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="inline-flex h-[42px] items-center justify-center rounded-md bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">
                    <i class="fas fa-plus mr-2"></i>Create token
                </button>
            </form>

            <div class="overflow-x-auto rounded-md border border-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Created</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Last used</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse ($apiTokens as $apiToken)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $apiToken->name }}</td>
                                <td class="px-4 py-3 text-sm text-gray-700">{{ $apiToken->created_at?->format('M j, Y') }}</td>
                                <td class="px-4 py-3 text-sm text-gray-700">{{ $apiToken->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.profile.api-tokens.destroy', $apiToken->id) }}"
                                          onsubmit="return confirm(@json('Revoke “'.$apiToken->name.'”? Anything using it will stop working immediately.'));">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex items-center rounded-md px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50">
                                            <i class="fas fa-ban mr-1"></i>Revoke
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-sm text-gray-500">No API tokens yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="rounded-md bg-gray-50 p-4">
                <h3 class="mb-2 text-sm font-semibold text-gray-900">Set up Claude Code</h3>
                <ol class="list-decimal space-y-2 pl-5 text-sm text-gray-700">
                    <li>Create a token above and add the settings snippet it shows to <code class="font-mono">~/.claude/settings.json</code>.</li>
                    <li>
                        <a href="{{ route('admin.profile.claude-skill') }}" class="font-semibold text-blue-700 hover:underline"><i class="fas fa-download mr-1"></i>Download the Claude skill</a>
                        and save it as <code class="font-mono">~/.claude/skills/admin-api/SKILL.md</code>.
                    </li>
                    <li>Restart Claude Code, then ask something like “what’s still in Testing on our newest truck?”</li>
                </ol>
                <p class="mt-3 text-xs text-gray-500">API base URL: <code class="font-mono">{{ $apiBaseUrl }}</code></p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $('[data-copy-text]').on('click', function () {
        const $button = $(this);
        const value = String($button.attr('data-copy-text') || '');
        const $icon = $button.find('i');

        if (!value || !navigator.clipboard) {
            return;
        }

        navigator.clipboard.writeText(value).then(function () {
            $icon.removeClass('fa-copy').addClass('fa-check');
            setTimeout(function () {
                $icon.removeClass('fa-check').addClass('fa-copy');
            }, 1200);
        });
    });
</script>
@endpush
