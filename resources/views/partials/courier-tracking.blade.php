{{-- Tracking para el cliente: $code (string|null), $url (string|null), $courier ('T&T'|'Sistrack') --}}
@if (filled($code))
    <div class="courier-tracking cluster">
        <span>Tracking {{ $courier }}:</span>
        <strong class="mono">{{ $code }}</strong>
        <button type="button" class="btn btn-sm btn-secondary"
                data-copy="{{ $code }}" onclick="navigator.clipboard?.writeText(this.dataset.copy).then(() => { const t = this.textContent; this.textContent = 'Copiado'; setTimeout(() => this.textContent = t, 1400); })">Copiar</button>
        @if (filled($url))
            <a class="small" href="{{ $url }}" target="_blank" rel="noopener">Ver seguimiento</a>
            <button type="button" class="btn btn-sm btn-secondary"
                    data-copy="{{ $url }}" onclick="navigator.clipboard?.writeText(this.dataset.copy).then(() => { const t = this.textContent; this.textContent = 'Enlace copiado'; setTimeout(() => this.textContent = t, 1400); })">Copiar enlace</button>
        @endif
    </div>
@else
    <span class="muted">Tracking: —</span>
@endif
