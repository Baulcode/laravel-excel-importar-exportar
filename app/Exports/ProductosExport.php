<?php

namespace App\Exports;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithFreezePane;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Exporta productos a XLSX o CSV.
 *
 * - FromQuery: en lugar de cargar todo en memoria, Laravel Excel recorre la
 *   consulta por bloques (chunks) de chunkSize() filas.
 * - Admite filtros (categoría y búsqueda) iguales a los del listado.
 * - Se puede descargar al momento (download) o generar en cola (queue).
 */
class ProductosExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomChunkSize, WithCustomCsvSettings, WithFreezePane, WithHeadings, WithMapping, WithStyles, WithTitle
{
    use Exportable;

    public function __construct(
        public readonly ?string $categoria = null,
        public readonly ?string $buscar = null,
    ) {}

    public function query(): Builder
    {
        // Orden estable y único (id) para que la paginación por chunks no
        // repita ni salte filas.
        return Producto::query()
            ->filtrar($this->categoria, $this->buscar)
            ->orderBy('id');
    }

    /** Número de filas que se leen de la base de datos en cada bloque. */
    public function chunkSize(): int
    {
        return 500;
    }

    public function headings(): array
    {
        return ['ID', 'SKU', 'Nombre', 'Categoría', 'Precio', 'Stock', 'Actualizado'];
    }

    /** @param  Producto  $producto */
    public function map(mixed $producto): array
    {
        return [
            $producto->id,
            $producto->sku,
            $producto->nombre,
            $producto->categoria,
            (float) $producto->precio,
            $producto->stock,
            // Las fechas se guardan como número de serie de Excel para que
            // el formato de columna las muestre como fecha real.
            Date::dateTimeToExcel($producto->updated_at),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1, // 1,234.56
            'F' => NumberFormat::FORMAT_NUMBER,
            'G' => 'dd/mm/yyyy hh:mm',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            // Fila 1 (cabeceras) en negrita con fondo gris claro.
            1 => [
                'font' => ['bold' => true],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E9ECEF']],
            ],
        ];
    }

    /** Deja fija la fila de cabeceras al desplazarse. */
    public function freezePane(): string
    {
        return 'A2';
    }

    public function title(): string
    {
        return 'Productos';
    }

    /** Solo afecta al CSV: BOM UTF-8 para que Excel muestre bien las tildes. */
    public function getCsvSettings(): array
    {
        return ['use_bom' => true, 'delimiter' => ','];
    }
}
