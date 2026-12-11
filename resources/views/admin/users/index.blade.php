@extends('layouts.admin')

@section('title', 'Users Management')
@section('page-title', 'Users Management')

@section('page-actions')
    @canAccess('users.create')
    <button type="button" data-open-invite class="mr-2 inline-flex items-center justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50">
        <i class="fas fa-link mr-2"></i>Invite User
    </button>
    <a href="{{ route('admin.users.create') }}" class="inline-flex items-center justify-center rounded-md bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">
        <i class="fas fa-plus mr-2"></i>Add New User
    </a>
    @endcanAccess
@endsection

@section('content')
<div class="space-y-6">
    @if ($canInvite)
        <div id="invite-user" class="bg-white rounded-lg shadow overflow-hidden">
            <details data-invite-panel class="group" @if (session('invitation_url') || $errors->any() || $pendingInvitations->isNotEmpty()) open @endif>
                <summary class="flex cursor-pointer items-center justify-between px-6 py-4 hover:bg-gray-50">
                    <span class="font-semibold text-gray-900">
                        <i class="fas fa-link mr-2 text-gray-500"></i>Invite links
                        @if ($pendingInvitations->isNotEmpty())
                            <span class="ml-2 inline-flex rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-800">{{ $pendingInvitations->count() }} pending</span>
                        @endif
                    </span>
                    <i class="fas fa-chevron-down text-gray-400 transition-transform group-open:rotate-180"></i>
                </summary>

                <div class="space-y-6 border-t border-gray-200 p-6">
                    <p class="text-sm text-gray-600">
                        Create a link and send it to the person you're adding. They open it, choose their own password, and get the role you pick here.
                        Each link works once and expires after {{ \App\Models\UserInvitation::VALID_FOR_DAYS }} days.
                    </p>

                    @if (session('invitation_url'))
                        <div class="rounded-md border border-green-300 bg-green-50 p-4 space-y-2">
                            <p class="text-sm font-semibold text-green-900"><i class="fas fa-check-circle mr-1"></i>Invite link ready</p>
                            <div class="flex gap-2">
                                <input type="text" readonly value="{{ session('invitation_url') }}" onclick="this.select()"
                                       class="min-w-0 flex-1 rounded-md border border-green-300 bg-white px-3 py-2 font-mono text-sm text-gray-900">
                                <button type="button" data-copy-text="{{ session('invitation_url') }}"
                                        class="inline-flex items-center rounded-md bg-green-700 px-3 text-sm font-semibold text-white hover:bg-green-800">
                                    <i class="fas fa-copy mr-2"></i>Copy
                                </button>
                            </div>
                            <p class="text-xs text-green-900">This is the only time the link is shown. Anyone with it can create an account, so send it only to the person you're inviting. If it gets lost, revoke it and make a new one.</p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('admin.users.invitations.store') }}" class="grid grid-cols-1 gap-4 md:grid-cols-4 md:items-end">
                        @csrf
                        <div>
                            <label for="invite-role" class="mb-1 block text-sm font-medium text-gray-700">Role <span class="text-red-500">*</span></label>
                            <select id="invite-role" name="role" required class="w-full rounded-md border border-gray-300 px-3 py-2">
                                <option value="">Select role</option>
                                @foreach ($inviteRoles as $roleName)
                                    <option value="{{ $roleName }}" @selected(old('role') === $roleName)>{{ $roleName }}</option>
                                @endforeach
                            </select>
                            @error('role') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="invite-name" class="mb-1 block text-sm font-medium text-gray-700">Name <span class="text-gray-400 font-normal">(optional)</span></label>
                            <input id="invite-name" type="text" name="name" value="{{ old('name') }}" maxlength="255" class="w-full rounded-md border border-gray-300 px-3 py-2">
                            @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="invite-email" class="mb-1 block text-sm font-medium text-gray-700">Email <span class="text-gray-400 font-normal">(optional, locks it)</span></label>
                            <input id="invite-email" type="email" name="email" value="{{ old('email') }}" maxlength="255" class="w-full rounded-md border border-gray-300 px-3 py-2">
                            @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="invite-platform" class="mb-1 block text-sm font-medium text-gray-700">Kit Platform</label>
                            <select id="invite-platform" name="platform" class="w-full rounded-md border border-gray-300 px-3 py-2">
                                <option value="">All / Not assigned</option>
                                <option value="amazon" @selected(old('platform') === 'amazon')>Amazon</option>
                                <option value="shopify" @selected(old('platform') === 'shopify')>Shopify</option>
                            </select>
                            @error('platform') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="md:col-span-4">
                            <button type="submit" class="inline-flex items-center rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                                <i class="fas fa-link mr-2"></i>Create invite link
                            </button>
                        </div>
                    </form>

                    @if ($pendingInvitations->isNotEmpty())
                        <div class="overflow-x-auto rounded-md border border-gray-200">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">For</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Role</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Created by</th>
                                        <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expires</th>
                                        <th class="px-4 py-3"></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @foreach ($pendingInvitations as $invitation)
                                        <tr>
                                            <td class="px-4 py-3 text-sm text-gray-900">
                                                {{ $invitation->name ?: '—' }}
                                                @if ($invitation->email)
                                                    <div class="text-xs text-gray-500">{{ $invitation->email }}</div>
                                                @endif
                                            </td>
                                            <td class="px-4 py-3 text-sm">
                                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">{{ $invitation->role }}</span>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-700">{{ $invitation->creator?->name ?? '—' }} <span class="text-gray-500">· {{ $invitation->created_at->diffForHumans() }}</span></td>
                                            <td class="px-4 py-3 text-sm text-gray-700">{{ $invitation->expires_at->diffForHumans() }}</td>
                                            <td class="px-4 py-3 text-right">
                                                <form method="POST" action="{{ route('admin.users.invitations.destroy', $invitation) }}" onsubmit="return confirm('Revoke this invite link? It will stop working immediately.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="inline-flex items-center rounded-md px-3 py-1.5 text-sm font-semibold text-red-700 hover:bg-red-50">
                                                        <i class="fas fa-ban mr-1"></i>Revoke
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </details>
        </div>
    @endif

    <x-admin.filter-bar
        :action="route('admin.users.index')"
        :preserve="[]"
        form-class="grid grid-cols-1 md:grid-cols-4 gap-4"
        actions-class="md:col-span-4 flex gap-2"
    >
        <x-admin.filter-field label="Search" for="search" class="md:col-span-2">
            <input type="text" id="search" name="search" value="{{ request('search') }}" placeholder="Search by name or email..."
                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
        </x-admin.filter-field>

        <x-admin.filter-field label="Role" for="role">
            <select id="role" name="role" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">All Roles</option>
                @foreach($filterRoles as $roleName)
                    <option value="{{ $roleName }}" @selected(request('role') === $roleName)>{{ $roleName }}</option>
                @endforeach
            </select>
        </x-admin.filter-field>

        <x-admin.filter-field label="Status" for="status">
            <select id="status" name="status" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                <option value="">All Status</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
            </select>
        </x-admin.filter-field>
    </x-admin.filter-bar>
    
    <div class="bg-white rounded-lg shadow overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">User</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Role</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Created</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($users as $user)
                    <tr class="hover:bg-gray-50">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div class="flex-shrink-0 h-10 w-10">
                                    <div class="h-10 w-10 rounded-full bg-gray-300 flex items-center justify-center">
                                        <i class="fas fa-user text-gray-600"></i>
                                    </div>
                                </div>
                                <div class="ml-4">
                                    <div class="text-sm font-medium text-gray-900">{{ $user->name }}</div>
                                    <div class="text-sm text-gray-500">{{ $user->email }}</div>
                                    @if ($user->authentik_id)
                                        <div class="mt-0.5 text-xs text-slate-500" title="Signs in with Authentik"><i class="fas fa-shield-halved mr-1"></i>Authentik</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            @php $rn = $user->roles->first()?->name ?? $user->role; @endphp
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-800">
                                {{ $rn }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $user->status === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">
                                {{ ucfirst($user->status) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                            {{ $user->created_at->format('M d, Y') }}
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
                            @canAccess('users.view')
                            <a href="{{ route('admin.users.show', $user) }}" class="text-blue-600 hover:text-blue-900"><i class="fas fa-eye"></i></a>
                            @endcanAccess
                            @canAccess('users.edit')
                            <a href="{{ route('admin.users.edit', $user) }}" class="text-green-600 hover:text-green-900"><i class="fas fa-edit"></i></a>
                            @endcanAccess
                            @canAccess('users.delete')
                            @if($user->id !== auth()->id())
                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="inline" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-600 hover:text-red-900"><i class="fas fa-trash"></i></button>
                            </form>
                            @endif
                            @endcanAccess
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-4 text-center text-gray-500">
                            <div class="flex flex-col items-center">
                                <i class="fas fa-users text-4xl text-gray-300 mb-2"></i>
                                <p>No users found</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        <x-admin.table-pagination :paginator="$users" />
    </div>
</div>
@endsection

@push('scripts')
<script>
    $('[data-open-invite]').on('click', function () {
        const panel = document.querySelector('[data-invite-panel]');
        panel.open = true;
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        document.getElementById('invite-role').focus({ preventScroll: true });
    });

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
