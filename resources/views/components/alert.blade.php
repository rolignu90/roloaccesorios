{{-- Inline notice. tone: info|ok|warn|danger|neutral. Optional <x-slot:actions>. --}}
@props(['tone' => 'info'])
<div {{ $attributes->class(['alert', 'alert-'.$tone]) }} role="{{ in_array($tone, ['danger', 'warn'], true) ? 'alert' : 'status' }}">
    <div>{{ $slot }}</div>
    @isset($actions)
        <div class="alert-actions">{{ $actions }}</div>
    @endisset
</div>
