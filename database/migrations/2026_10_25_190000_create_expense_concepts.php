<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Conceptos iniciales a partir de las descripciones usadas hasta ahora.
     * Orden = prioridad de coincidencia al clasificar gastos existentes.
     *
     * @var list<array{name: string, category: string, keywords: list<string>}>
     */
    private array $concepts = [
        ['name' => 'Comisiones de venta', 'category' => 'Comisiones de venta', 'keywords' => ['comision']],
        ['name' => 'IA / bot de WhatsApp', 'category' => 'Marketing', 'keywords' => ['ia', 'wha', 'whatsapp', 'bot']],
        ['name' => 'Publicidad Meta (Facebook/Instagram)', 'category' => 'Marketing', 'keywords' => ['meta', 'ads', 'facebook', 'instagram']],
        ['name' => 'Salario Marve', 'category' => 'Planilla', 'keywords' => ['marve']],
        ['name' => 'Contabilidad', 'category' => 'Servicios', 'keywords' => ['contabilidad', 'contador']],
        ['name' => 'Facturación electrónica', 'category' => 'Servicios', 'keywords' => ['factura', 'facturallama', 'facturacion']],
        ['name' => 'IVA e impuestos', 'category' => 'Otros', 'keywords' => ['iva', 'impuesto', 'impuestos']],
        ['name' => 'Electricidad y servicios del local', 'category' => 'Servicios', 'keywords' => ['electricidad', 'luz', 'internet']],
        ['name' => 'Empaque (bolsas, cinta, etiquetas)', 'category' => 'Otros', 'keywords' => ['bolsa', 'bolsas', 'cinta', 'fleje', 'etiqueta', 'etiquetas', 'empaque']],
        ['name' => 'Renta del local', 'category' => 'Renta', 'keywords' => ['local', 'renta', 'alquiler']],
        ['name' => 'Equipo y herramientas', 'category' => 'Otros', 'keywords' => ['celular', 'telefono', 'impresora', 'equipo']],
        ['name' => 'Transporte', 'category' => 'Transporte', 'keywords' => ['transporte', 'gasolina', 'uber', 'pasaje']],
    ];

    public function up(): void
    {
        Schema::create('expense_concepts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->foreignId('expense_category_id')->nullable()->constrained('expense_categories')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('expense_concept_id')->nullable()->after('expense_category_id')->constrained('expense_concepts')->nullOnDelete();
        });

        $categories = DB::table('expense_categories')->pluck('id', 'name');
        $conceptIds = [];
        foreach ($this->concepts as $concept) {
            $conceptIds[$concept['name']] = DB::table('expense_concepts')->insertGetId([
                'name' => $concept['name'],
                'expense_category_id' => $categories[$concept['category']] ?? null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach (DB::table('expenses')->get(['id', 'description']) as $expense) {
            $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii((string) $expense->description)), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($this->concepts as $concept) {
                $hit = collect($words)->contains(fn (string $word) => collect($concept['keywords'])->contains(
                    fn (string $keyword) => $word === $keyword || (strlen($keyword) >= 5 && str_starts_with($word, $keyword))
                ));
                if ($hit) {
                    DB::table('expenses')->where('id', $expense->id)->update(['expense_concept_id' => $conceptIds[$concept['name']]]);
                    break;
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('expense_concept_id');
        });
        Schema::dropIfExists('expense_concepts');
    }
};
