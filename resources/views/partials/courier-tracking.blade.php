{{-- Tracking para el cliente: $code (string|null), $url (string|null), $courier ('T&T'|'Sistrack') --}}
@if (filled($code))
    <div class="courier-tracking" style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
        <span>Tracking {{ $courier }}:</span>
        <strong style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:1.05rem;letter-spacing:.02em">{{ $code }}</strong>
        <button type="button" class="btn btn-secondary" style="padding:.15rem .5rem;font-size:.78rem"
                data-copy="{{ $code }}" onclick="navigator.clipboard?.writeText(this.dataset.copy).then(() => { const t = this.textContent; this.textContent = 'Copiado'; setTimeout(() => this.textContent = t, 1400); })">Copiar</button>
        @if (filled($url))
            <a href="{{ $url }}" target="_blank" rel="noopener" style="font-size:.85rem">Ver seguimiento</a>
            <button type="button" class="btn btn-secondary" style="padding:.15rem .5rem;font-size:.78rem"
                    data-copy="{{ $url }}" onclick="navigator.clipboard?.writeText(this.dataset.copy).then(() => { const t = this.textContent; this.textContent = 'Enlace copiado'; setTimeout(() => this.textContent = t, 1400); })">Copiar enlace</button>
        @endif
    </div>
@else
    <span class="muted">Tracking: —</span>
@endif
