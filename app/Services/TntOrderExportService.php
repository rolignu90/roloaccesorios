<?php

namespace App\Services;

use App\Models\Sale;
use App\Support\ElSalvadorGeo;
use App\Support\PhoneNumbers;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Exporta ventas al Excel de importación masiva de T&T (Express El Salvador / Facilito ERP).
 * Rellena la hoja ORDENES de la plantilla oficial para conservar listas y catálogos.
 */
class TntOrderExportService
{
    public const COLUMNS = [
        'nombre',
        'telefono',
        'email',
        'direccion',
        'referencia',
        'departamento',
        'municipio',
        'contenido',
        'cantidad_bultos',
        'valor_declarado',
        'observaciones',
        'monto_cod',
        'id_comercio',
        'tipo_envio',
        'agencia_origen',
        'agencia_destino',
        'lugar_encuentro',
    ];

    private const NUMERIC_COLUMNS = ['cantidad_bultos', 'valor_declarado', 'monto_cod'];

    /** Nombres del catálogo local que difieren del catálogo T&T. */
    private const MUNICIPALITY_ALIASES = [
        'chalatenango' => [
            'sanjosecancasquecancasque' => 'San José Cancasque',
            'cancasque' => 'San José Cancasque',
            'sanjoselasfloreslasflores' => 'San José Las Flores',
            'lasflores' => 'San José Las Flores',
        ],
        'launion' => [
            'sanjose' => 'San José La Fuente',
            'lilisque' => 'Lislique',
        ],
    ];

    /** @var array{departamentos: list<string>, municipios: array<string, list<string>>}|null */
    private ?array $catalog = null;

    public function __construct(private SaleLabelExportService $labels) {}

    /**
     * @return Builder<Sale>
     */
    public function exportableQuery(bool $includeExported = false): Builder
    {
        $codes = config('tnt.carrier_codes', []);

        return Sale::query()
            ->with(['customer', 'seller', 'items.product', 'shippingCarrier'])
            ->where('status', Sale::STATUS_CONFIRMED)
            ->where('has_shipping', true)
            ->whereHas('shippingCarrier', fn (Builder $q) => $q->whereIn('code', $codes))
            ->where(function (Builder $q) {
                $q->whereNull('sistrack_status')
                    ->orWhere('sistrack_status', '!=', Sale::SISTRACK_SENT);
            })
            ->when(! $includeExported, fn (Builder $q) => $q->whereNull('tnt_exported_at'))
            ->orderBy('sold_at');
    }

    /**
     * @return Collection<int, Sale>
     */
    public function salesForDate(Carbon $date, bool $includeExported = false): Collection
    {
        return $this->exportableQuery($includeExported)
            ->whereDate('sold_at', $date->toDateString())
            ->get();
    }

    /**
     * @param  list<int|string>  $saleIds
     * @return Collection<int, Sale>
     */
    public function salesForIds(array $saleIds, bool $includeExported = false): Collection
    {
        $ids = collect($saleIds)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if ($ids === []) {
            return collect();
        }

        return $this->exportableQuery($includeExported)->whereIn('id', $ids)->get();
    }

    /**
     * @param  Collection<int, Sale>  $sales
     * @return array{rows: list<array<string, string|float|int|null>>, errors: list<string>}
     */
    public function buildRows(Collection $sales): array
    {
        $rows = [];
        $errors = [];

        foreach ($sales as $sale) {
            try {
                $rows[] = $this->mapSale($sale);
            } catch (RuntimeException $e) {
                $errors[] = $sale->number.': '.$e->getMessage();
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * @return array<string, string|float|int|null>
     */
    public function mapSale(Sale $sale): array
    {
        $customer = $sale->customer;
        if (! $customer) {
            throw new RuntimeException('sin cliente.');
        }

        $name = trim((string) $customer->name);
        $phone = PhoneNumbers::primary($customer->phone) ?? '';
        $address = trim((string) $customer->address);

        $missing = array_keys(array_filter([
            'nombre' => $name === '',
            'teléfono' => $phone === '',
            'dirección' => $address === '',
        ]));
        if ($missing !== []) {
            throw new RuntimeException('falta '.implode(', ', $missing).' del cliente '.$customer->name.'.');
        }

        [$department, $municipality] = $this->mapLocation($customer->department, $customer->municipality);

        $content = (string) ($this->labels->mapSale($sale)['DESCRIPCION'] ?? $sale->number);

        // T&T exige valor declarado > 0; ventas en $0 (cambios/regalos) declaran su costo.
        $declared = round($sale->productsTotalWithVat(), 2);
        if ($declared <= 0) {
            $declared = round((float) $sale->total, 2);
        }
        if ($declared <= 0) {
            $declared = round((float) $sale->cogs_total, 2);
        }
        if ($declared <= 0) {
            $declared = 1.0;
        }

        $observations = PhoneNumbers::appendSecondaryToNotes(
            (string) ($sale->notes ?? ''),
            $customer->phone,
        );
        if ($sale->isPaidBeforeShipping()) {
            $observations = trim($observations."\nPagado. Cobrar $0.00.");
        }

        return [
            'nombre' => $name,
            'telefono' => $phone,
            'email' => trim((string) $customer->email) ?: null,
            'direccion' => $address,
            'referencia' => null,
            'departamento' => $department,
            'municipio' => $municipality,
            'contenido' => Str::limit($content, 250, ''),
            'cantidad_bultos' => 1,
            'valor_declarado' => $declared,
            'observaciones' => $observations !== '' ? $observations : null,
            'monto_cod' => round($sale->sistrackCollectAmount(), 2),
            'id_comercio' => $sale->number,
            'tipo_envio' => \App\Support\TntAgencies::EXCEL_TYPE_LABELS[$sale->tntDeliveryType()]
                ?? (string) config('tnt.default_shipping_type', 'puerta a puerta'),
            'agencia_origen' => $sale->isAgencyToAgency()
                ? \App\Support\TntAgencies::name((int) ($sale->tnt_origin_agency_id ?: config('tnt.default_origin_agency_id')))
                : null,
            'agencia_destino' => $sale->isAgencyToAgency()
                ? \App\Support\TntAgencies::name((int) $sale->tnt_destination_agency_id)
                : null,
            'lugar_encuentro' => null,
        ];
    }

    /**
     * Genera el .xlsx a partir de la plantilla oficial y marca las ventas como exportadas.
     *
     * @param  Collection<int, Sale>  $sales
     * @param  list<array<string, string|float|int|null>>  $rows
     */
    public function download(Collection $sales, array $rows, string $filenameSuffix): BinaryFileResponse
    {
        $batch = 'TNT-'.now()->format('Ymd-His');
        $path = $this->writeWorkbook($rows);

        DB::transaction(function () use ($sales, $batch) {
            Sale::query()
                ->whereIn('id', $sales->pluck('id'))
                ->update([
                    'tnt_exported_at' => now(),
                    'tnt_export_batch' => $batch,
                ]);
        });

        return response()
            ->download($path, 'ordenes-tnt-'.$filenameSuffix.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    /**
     * @param  list<array<string, string|float|int|null>>  $rows
     */
    public function writeWorkbook(array $rows): string
    {
        $template = (string) config('tnt.template_path');
        if (! is_file($template)) {
            throw new RuntimeException('No se encontró la plantilla T&T en '.$template.'.');
        }

        $path = tempnam(sys_get_temp_dir(), 'tnt').'.xlsx';
        if (! copy($template, $path)) {
            throw new RuntimeException('No se pudo preparar el archivo T&T.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('No se pudo abrir la plantilla T&T.');
        }

        $sheetPath = 'xl/worksheets/sheet1.xml';
        $xml = $zip->getFromName($sheetPath);
        if ($xml === false || ! preg_match('/<row r="1"[^>]*>.*?<\/row>/s', $xml, $header)) {
            $zip->close();
            throw new RuntimeException('La plantilla T&T no tiene la hoja ORDENES esperada.');
        }

        $body = $header[0];
        foreach (array_values($rows) as $i => $row) {
            $body .= $this->rowXml($i + 2, $row);
        }

        $start = strpos($xml, '<sheetData>');
        $end = strpos($xml, '</sheetData>');
        if ($start === false || $end === false) {
            $zip->close();
            throw new RuntimeException('La plantilla T&T no tiene la hoja ORDENES esperada.');
        }

        $lastRow = max(count($rows) + 1, 1);
        $xml = substr($xml, 0, $start).'<sheetData>'.$body.substr($xml, $end);
        $xml = preg_replace_callback(
            '/<dimension ref="[^"]*"\/>/',
            fn () => '<dimension ref="A1:Q'.$lastRow.'"/>',
            $xml,
            1,
        );

        $zip->addFromString($sheetPath, (string) $xml);
        $zip->close();

        return $path;
    }

    /**
     * @param  array<string, string|float|int|null>  $row
     */
    private function rowXml(int $r, array $row): string
    {
        $cells = '';
        foreach (self::COLUMNS as $index => $column) {
            $value = $row[$column] ?? null;
            if ($value === null || $value === '') {
                continue;
            }

            $ref = chr(65 + $index).$r;
            if (in_array($column, self::NUMERIC_COLUMNS, true) && is_numeric($value)) {
                $cells .= '<c r="'.$ref.'"><v>'.$this->numeric($value).'</v></c>';

                continue;
            }

            $text = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $cells .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }

        return '<row r="'.$r.'" spans="1:17">'.$cells.'</row>';
    }

    private function numeric(float|int|string $value): string
    {
        $number = round((float) $value, 2);

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.') ?: '0';
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function mapLocation(?string $department, ?string $municipality): array
    {
        $catalog = $this->catalog();

        $dept = $this->match($department, $catalog['departamentos']);
        if ($dept === null) {
            throw new RuntimeException('departamento "'.($department ?: 'vacío').'" no existe en T&T.');
        }

        $municipality = ElSalvadorGeo::canonicalizeMunicipality($department, $municipality);
        $options = $catalog['municipios'][$dept] ?? [];
        $alias = self::MUNICIPALITY_ALIASES[$this->normalize($dept)][$this->normalize((string) $municipality)] ?? null;

        $mun = $alias ?? $this->match($municipality, $options);
        if ($mun === null || ! in_array($mun, $options, true)) {
            throw new RuntimeException('municipio "'.($municipality ?: 'vacío').'" no existe en '.$dept.' (T&T).');
        }

        return [$dept, $mun];
    }

    /**
     * @return array{departamentos: list<string>, municipios: array<string, list<string>>}
     */
    private function catalog(): array
    {
        if ($this->catalog === null) {
            $path = (string) config('tnt.catalog_path');
            $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            if (! is_array($data) || empty($data['departamentos']) || empty($data['municipios'])) {
                throw new RuntimeException('Catálogo T&T no disponible.');
            }
            $this->catalog = $data;
        }

        return $this->catalog;
    }

    /**
     * @param  list<string>  $options
     */
    private function match(?string $value, array $options): ?string
    {
        if (! filled($value)) {
            return null;
        }

        $needle = $this->normalize($value);
        if ($needle === 'chaletenango') {
            $needle = 'chalatenango';
        }

        foreach ($options as $option) {
            if ($this->normalize($option) === $needle) {
                return $option;
            }
        }

        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($options as $option) {
            $opt = $this->normalize($option);
            $distance = levenshtein($needle, $opt);
            $threshold = max(strlen($needle), strlen($opt)) <= 8 ? 1 : 2;
            if ($distance <= $threshold && $distance < $bestDistance) {
                $best = $option;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    private function normalize(string $value): string
    {
        $value = Str::lower(trim($value));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if (is_string($ascii) && $ascii !== '') {
            $value = $ascii;
        }

        return preg_replace('/[^a-z0-9]+/', '', $value) ?? $value;
    }
}
