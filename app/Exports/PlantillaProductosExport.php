<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Plantilla vacía para importar: solo la fila de cabeceras que espera
 * ProductosImport (nombre, sku, precio, stock, categoria).
 */
class PlantillaProductosExport implements FromArray, WithColumnFormatting, WithColumnWidths, WithHeadings, WithStyles, WithTitle
{
    use Exportable;

    public function array(): array
    {
        return [];
    }

    public function headings(): array
    {
        return ['nombre', 'sku', 'precio', 'stock', 'categoria'];
    }

    /** Anchos fijos: al estar vacía, el autoajuste solo mediría las cabeceras. */
    public function columnWidths(): array
    {
        return ['A' => 40, 'B' => 16, 'C' => 12, 'D' => 10, 'E' => 20];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_NUMBER_00,
            'D' => NumberFormat::FORMAT_NUMBER,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return 'Productos';
    }
}
