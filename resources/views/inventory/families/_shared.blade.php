{{-- Casillas de qué comparte la familia. Requiere $shared (grupos marcados); $form opcional si las casillas están fuera del <form>. --}}
<input type="hidden" name="shared_present" value="1" @isset($form) form="{{ $form }}" @endisset>
<div class="cluster" data-shared-groups>
    @foreach (\App\Models\ProductFamily::GROUP_LABELS as $group => $label)
        <label class="check">
            <input type="checkbox" name="shared[]" value="{{ $group }}" @isset($form) form="{{ $form }}" @endisset @checked(in_array($group, $shared, true))>
            {{ $label }}
        </label>
    @endforeach
</div>
@once
    <script>
    (() => {
        const sync = () => document.querySelectorAll('[data-shared-groups]').forEach((box) => {
            const form = box.closest('form');
            box.querySelectorAll('input[name="shared[]"]').forEach((input) => {
                form?.querySelectorAll('[data-group="' + input.value + '"]').forEach((el) => { el.hidden = ! input.checked; });
            });
        });
        document.addEventListener('change', (e) => { if (e.target.matches('[data-shared-groups] input')) sync(); });
        document.addEventListener('DOMContentLoaded', sync);
        sync();
    })();
    </script>
@endonce
