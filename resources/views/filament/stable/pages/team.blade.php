<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('stable_panel.team.intro') }}</p>

    <ul class="grid gap-2 text-sm text-gray-600 dark:text-gray-300 sm:grid-cols-3">
        @foreach (\App\Enums\StableRole::cases() as $role)
            <li class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <span class="font-medium text-gray-950 dark:text-white">{{ $role->label() }}</span>
                <span class="block">{{ $role->description() }}</span>
            </li>
        @endforeach
    </ul>

    {{ $this->table }}
</x-filament-panels::page>
