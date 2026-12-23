<x-filament-panels::page>
    <x-filament::section heading="Workspaces">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left">
                    <th class="py-2">Workspace</th>
                    <th class="py-2">Files</th>
                    <th class="py-2">Storage</th>
                    <th class="py-2">Quota granted</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->workspaceRows() as $row)
                    <tr>
                        <td class="py-1">{{ $row['name'] }}</td>
                        <td class="py-1">{{ $row['files'] }}</td>
                        <td class="py-1">{{ $this->megabytes($row['storage_bytes']) }}</td>
                        <td class="py-1">{{ $row['granted'] ? 'Yes' : 'Default plan' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-2">No workspace has stored a document yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>

    <x-filament::section heading="Recent uploads">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-left">
                    <th class="py-2">When</th>
                    <th class="py-2">Workspace</th>
                    <th class="py-2">Document</th>
                    <th class="py-2">File</th>
                    <th class="py-2">Size</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->recentUploads() as $row)
                    <tr>
                        <td class="py-1">{{ $row['at'] }}</td>
                        <td class="py-1">{{ $row['workspace'] }}</td>
                        <td class="py-1">{{ $row['document'] }}</td>
                        <td class="py-1">{{ $row['file_name'] }}</td>
                        <td class="py-1">{{ $this->megabytes($row['size']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-2">No uploads yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
