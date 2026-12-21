<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex justify-end">
            <x-filament::button type="submit" icon="heroicon-m-check" size="lg">
                {{ __('Enregistrer les paramètres du site') }}
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
