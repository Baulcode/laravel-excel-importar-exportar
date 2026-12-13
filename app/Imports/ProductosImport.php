<?php

namespace App\Imports;

use App\Models\Producto;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\SkipsFailures;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithUpsertColumns;
use Maatwebsite\Excel\Concerns\WithUpserts;
use Maatwebsite\Excel\Concerns\WithValidation;

/**
 * Importa productos desde XLSX o CSV.
 *
 * - WithHeadingRow: la fila 1 contiene los nombres de columna; cada fila llega
 *   como array asociativo ['nombre' => ..., 'sku' => ...]. Las cabeceras se
 *   normalizan (slug), así que "Categoría" se lee como "categoria".
 * - WithValidation + SkipsOnFailure: cada fila se valida por separado; las
 *   inválidas se saltan y se guardan en failures() con su número de fila.
 * - WithUpserts: si el SKU ya existe, se actualiza en lugar de duplicarse.
 * - WithBatchInserts + WithChunkReading: el archivo se lee por bloques y se
 *   escribe en la base de datos por lotes, para soportar archivos grandes.
 */
class ProductosImport implements SkipsEmptyRows, SkipsOnFailure, ToModel, WithBatchInserts, WithChunkReading, WithHeadingRow, WithUpsertColumns, WithUpserts, WithValidation
{
    use Importable;
    use SkipsFailures;

    /** Filas válidas que se han enviado a la base de datos. */
    public int $filasProcesadas = 0;

    public function model(array $row): Producto
    {
        // Solo llegan aquí las filas que han pasado la validación.
        $this->filasProcesadas++;

        return new Producto([
            'nombre' => $row['nombre'],
            'sku' => $row['sku'],
            'precio' => $row['precio'],
            'stock' => (int) $row['stock'],
            'categoria' => $row['categoria'],
        ]);
    }

    /**
     * Se ejecuta antes de validar cada fila: limpia espacios, pone el SKU en
     * mayúsculas y acepta precios con coma decimal ("12,50" o "1.234,50").
     */
    public function prepareForValidation(array $row, int $index): array
    {
        foreach (['nombre', 'sku', 'categoria'] as $campo) {
            if (isset($row[$campo])) {
                $row[$campo] = trim((string) $row[$campo]);
            }
        }

        if (isset($row['sku'])) {
            $row['sku'] = mb_strtoupper($row['sku']);
        }

        if (isset($row['precio']) && is_string($row['precio'])) {
            $precio = str_replace(' ', '', $row['precio']);
            if (str_contains($precio, ',')) {
                $precio = str_replace(['.', ','], ['', '.'], $precio);
            }
            $row['precio'] = $precio;
        }

        return $row;
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            // distinct: el mismo SKU no puede repetirse dentro del mismo lote.
            'sku' => ['required', 'string', 'max:50', 'distinct'],
            'precio' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'stock' => ['required', 'integer', 'min:0'],
            'categoria' => ['required', 'string', 'max:100'],
        ];
    }

    public function customValidationMessages(): array
    {
        return [
            'nombre.required' => 'El nombre es obligatorio.',
            'nombre.max' => 'El nombre no puede superar 255 caracteres.',
            'sku.required' => 'El SKU es obligatorio.',
            'sku.max' => 'El SKU no puede superar 50 caracteres.',
            'sku.distinct' => 'El SKU está repetido en el archivo.',
            'precio.required' => 'El precio es obligatorio.',
            'precio.numeric' => 'El precio debe ser un número.',
            'precio.min' => 'El precio no puede ser negativo.',
            'precio.max' => 'El precio es demasiado alto.',
            'stock.required' => 'El stock es obligatorio.',
            'stock.integer' => 'El stock debe ser un número entero.',
            'stock.min' => 'El stock no puede ser negativo.',
            'categoria.required' => 'La categoría es obligatoria.',
            'categoria.max' => 'La categoría no puede superar 100 caracteres.',
        ];
    }

    /** Columna única que decide si se inserta o se actualiza. */
    public function uniqueBy(): string
    {
        return 'sku';
    }

    /** Columnas que se actualizan cuando el SKU ya existe. */
    public function upsertColumns(): array
    {
        return ['nombre', 'precio', 'stock', 'categoria', 'updated_at'];
    }

    public function batchSize(): int
    {
        return 200;
    }

    public function chunkSize(): int
    {
        return 1000;
    }
}
