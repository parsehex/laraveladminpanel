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

    @if (\App\Support\AuthentikLogin::isConfigured())
        <div id="authentik" class="mt-6 bg-white rounded-lg shadow p-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900"><i class="fas fa-shield-halved mr-2 text-slate-500"></i>Authentik sign-in</h2>
                    @if ($user->authentik_id)
                        <p class="mt-1 text-sm text-green-700"><i class="fas fa-check-circle mr-1"></i>Connected. You can sign in with the “{{ \App\Support\AuthentikLogin::buttonLabel() }}” button.</p>
                    @else
                        <p class="mt-1 text-sm text-gray-600">Connect your Authentik account to sign in here without a password.</p>
                    @endif
                </div>
                <form method="POST" action="{{ route('admin.profile.authentik.connect') }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">
                        <i class="fas fa-link mr-2"></i>{{ $user->authentik_id ? 'Reconnect' : 'Connect Authentik' }}
                    </button>
                </form>
            </div>
        </div>
    @endif

    <div id="api-access" class="mt-6 bg-white rounded-lg shadow overflow-hidden">
        <div class="bg-slate-700 px-6 py-4">
            <h2 class="text-xl font-semibold text-white">API access</h2>
        </div>

        <div class="space-y-6 p-6">
            <div class="space-y-2 text-sm text-gray-600">
                <p>
                    An API token lets Claude Code look up trucks, inventory, models, parts and sales as you, and, if you allow it, make changes.
                    It can only see and do what your account can here, and changes it makes are marked “via API” in activity and item history.
                </p>
                <p>
                    <span class="font-semibold text-gray-800">To connect Claude Code:</span>
                    create a token below, then copy the instructions that appear and paste them into Claude Code. It sets everything up for you.
                    Claude always reads the latest instructions from this site, so you won't need to redo this when things change.
                </p>
            </div>

            @if ($claudeSetupPrompt)
                <div class="rounded-md border border-green-300 bg-green-50 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-green-900">
                            <i class="fas fa-terminal mr-1"></i>Paste this into Claude Code
                        </p>
                        <button type="button" data-copy-text="{{ $claudeSetupPrompt }}"
                                class="inline-flex items-center rounded-md bg-green-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-green-800">
                            <i class="fas fa-copy mr-2"></i>Copy instructions
                        </button>
                    </div>
                    <pre class="max-h-72 overflow-auto whitespace-pre-wrap break-all rounded-md bg-slate-900 p-3 text-xs text-slate-100">{{ $claudeSetupPrompt }}</pre>
                    <p class="text-xs text-green-900">
                        This is the only time the token is shown. It includes your token, so only paste it into Claude Code, not into email or chat.
                        If you lose it, revoke the token and create a new one.
                    </p>
                    <details class="text-xs text-green-900">
                        <summary class="cursor-pointer font-semibold">Just the token, for other tools</summary>
                        <div class="mt-2 flex gap-2">
                            <input type="text" readonly value="{{ $newApiToken }}"
                                   class="min-w-0 flex-1 rounded-md border border-green-300 bg-white px-3 py-2 font-mono text-sm text-gray-900"
                                   onclick="this.select()">
                            <button type="button" data-copy-text="{{ $newApiToken }}"
                                    class="inline-flex h-[38px] w-[42px] flex-shrink-0 items-center justify-center rounded-md bg-green-700 text-white hover:bg-green-800"
                                    aria-label="Copy token" title="Copy token">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </details>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.profile.api-tokens.store') }}" class="space-y-3">
                @csrf
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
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
                </div>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="hidden" name="allow_changes" value="0">
                    <input type="checkbox" name="allow_changes" value="1" class="mt-0.5 rounded border-gray-300"
                           @checked(old('allow_changes', '1') === '1')>
                    <span>
                        <span class="font-medium">Allow changes</span>
                        <span class="text-gray-500">— let this token update items, statuses, locations and sales, and add items and models. Leave unticked for look-ups only.</span>
                    </span>
                </label>
            </form>

            <div class="overflow-x-auto rounded-md border border-gray-200">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Access</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Created</th>
                            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Last used</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse ($apiTokens as $apiToken)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $apiToken->name }}</td>
                                <td class="px-4 py-3 text-sm text-gray-700">
                                    @if ($apiToken->can(\App\Http\Controllers\Admin\ApiTokenController::WRITE))
                                        <span class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Look up &amp; change</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700">Look up only</span>
                                    @endif
                                </td>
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
                                <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">No API tokens yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="text-xs text-gray-500">
                Once it's set up, try asking Claude Code something like “what’s still in Testing on our newest truck?”
                Revoking a token cuts off anything using it immediately.
            </p>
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
