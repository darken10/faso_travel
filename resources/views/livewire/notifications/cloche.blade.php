@php $survol = $espace === 'admin' ? 'hover:text-amber-600 hover:bg-amber-50' : 'hover:text-blue-600 hover:bg-blue-50'; @endphp
<div class="relative" x-data="{ ouvert: false }" x-on:keydown.escape="ouvert = false" x-on:click.outside="ouvert = false" wire:poll.60s.visible>
    <button type="button" x-on:click="ouvert = !ouvert" :aria-expanded="ouvert" aria-label="Notifications{{ $nonLues ? ', '.$nonLues.' non lues' : '' }}" class="relative p-2 rounded-lg text-gray-500 {{ $survol }} transition-colors">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
        @if($nonLues > 0)
            <span class="absolute -top-0.5 -right-0.5 min-w-4 h-4 px-1 bg-red-600 text-white text-[10px] font-bold rounded-full flex items-center justify-center">{{ $nonLues > 99 ? '99+' : $nonLues }}</span>
        @endif
    </button>

    <div x-show="ouvert" x-cloak class="absolute right-0 mt-2 w-96 max-w-[calc(100vw-2rem)] bg-white border border-gray-200 rounded-xl shadow-xl z-50 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <p class="text-sm font-semibold text-gray-800">Notifications</p>
            @if($nonLues > 0)<button type="button" wire:click="toutLire" class="text-sm text-blue-700 hover:underline">Tout marquer comme lu</button>@endif
        </div>
        <ul class="max-h-96 overflow-y-auto divide-y divide-gray-100">
            @forelse($dernieres as $n)
                <li wire:key="cloche-{{ $n['id'] }}">@include('livewire.notifications.ligne')</li>
            @empty
                <li class="px-4 py-8 text-center text-sm text-gray-500">Aucune notification.</li>
            @endforelse
        </ul>
        <a href="{{ route('panel.'.$espace.'.notifications') }}" class="block px-4 py-3 text-center text-sm font-medium text-blue-700 border-t border-gray-100 hover:bg-gray-50">Voir toutes les notifications</a>
    </div>
</div>
