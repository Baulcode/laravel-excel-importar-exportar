<?php

namespace Tests\Unit;

use App\Imports\ProductosImport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PrepararFilaTest extends TestCase
{
    public static function precios(): array
    {
        return [
            'punto decimal' => ['12.50', '12.50'],
            'coma decimal' => ['12,50', '12.50'],
            'miles y coma' => ['1.234,50', '1234.50'],
            'con espacios' => [' 9,99 ', '9.99'],
            'número de Excel' => [7.5, 7.5],
        ];
    }

    #[DataProvider('precios')]
    public function test_normaliza_el_precio(mixed $entrada, mixed $esperado): void
    {
        $fila = (new ProductosImport)->prepareForValidation(['precio' => $entrada], 2);

        $this->assertSame($esperado, $fila['precio']);
    }

    public function test_limpia_textos_y_pone_el_sku_en_mayusculas(): void
    {
        $fila = (new ProductosImport)->prepareForValidation(
            ['nombre' => '  Lápiz ', 'sku' => ' abc-1 ', 'categoria' => ' Papelería'],
            2,
        );

        $this->assertSame(['nombre' => 'Lápiz', 'sku' => 'ABC-1', 'categoria' => 'Papelería'], $fila);
    }
}
