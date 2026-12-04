@props([
    'tokenName' => null,
])

{{-- Marks a change made with an API token (e.g. by Claude Code) rather than in the admin site. --}}
<span title="{{ $tokenName ? 'Made through the API with the token “'.$tokenName.'”' : 'Made through the API' }}"
      {{ $attributes->class(['inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-indigo-100 px-2 py-0.5 align-middle text-xs font-semibold leading-none text-indigo-800']) }}>
    <i class="fas fa-plug text-[10px]" aria-hidden="true"></i>via API
</span>
