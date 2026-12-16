{{-- Scrollable table. <x-table class="table-compact"><thead>…</thead><tbody>…</tbody><tfoot>…</tfoot></x-table> --}}
<div class="table-wrap">
    <table {{ $attributes }}>
        {{ $slot }}
    </table>
</div>
