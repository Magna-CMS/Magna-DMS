<x-filament-panels::page>
    <form wire:submit="saveDefaultPlan" class="space-y-4">
        {{ $this->defaultPlanForm }}

        <x-filament::button type="submit">Save default plan</x-filament::button>
    </form>

    <form wire:submit="saveGrant" class="space-y-4">
        {{ $this->grantForm }}

        <x-filament::button type="submit">Save grant</x-filament::button>
    </form>

    <x-filament::section heading="Workspace grants">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left">
                    <th class="py-2">Workspace</th>
                    <th class="py-2">Enabled</th>
                    <th class="py-2">Storage (MB)</th>
                    <th class="py-2">Files</th>
                    <th class="py-2">Note</th>
                    <th class="py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->grants() as $grant)
                    <tr>
                        <td class="py-1">{{ $grant->workspace_id }}</td>
                        <td class="py-1">{{ $grant->enabled ? 'Yes' : 'No' }}</td>
                        <td class="py-1">{{ $grant->storage_mb ?? 'Unlimited' }}</td>
                        <td class="py-1">{{ $grant->files ?? 'Unlimited' }}</td>
                        <td class="py-1">{{ $grant->note }}</td>
                        <td class="py-1">
                            <x-filament::button size="xs" color="danger" wire:click="revokeGrant('{{ $grant->workspace_id }}')">Remove</x-filament::button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-2">No workspace has its own grant; the default plan applies to all.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
