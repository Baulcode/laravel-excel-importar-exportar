<?php

namespace Database\Seeders;

use App\Models\Producto;
use Illuminate\Database\Seeder;

/**
 * Crea 50 productos de ejemplo con datos fijos (siempre los mismos),
 * con SKU PRD-0001 ... PRD-0050.
 */
class ProductoSeeder extends Seeder
{
    public function run(): void
    {
        $catalogo = [
            'Electrónica' => ['Ratón inalámbrico', 'Teclado mecánico', 'Monitor 24"', 'Auriculares Bluetooth', 'Webcam HD', 'Hub USB-C', 'Disco SSD 1TB', 'Memoria USB 64GB', 'Cargador rápido 65W', 'Altavoz portátil'],
            'Oficina' => ['Silla ergonómica', 'Escritorio elevable', 'Lámpara LED de escritorio', 'Reposapiés', 'Soporte para monitor', 'Archivador metálico', 'Pizarra blanca', 'Perchero de pie', 'Bandeja organizadora', 'Papelera de malla'],
            'Hogar' => ['Cafetera de goteo', 'Hervidor eléctrico', 'Juego de sartenes', 'Tostadora', 'Batidora de vaso', 'Aspiradora de mano', 'Plancha de vapor', 'Ventilador de torre', 'Juego de toallas', 'Reloj de pared'],
            'Ferretería' => ['Taladro percutor', 'Juego de destornilladores', 'Cinta métrica 5m', 'Martillo de carpintero', 'Nivel de burbuja', 'Llave inglesa', 'Caja de herramientas', 'Alicates universales', 'Sierra de mano', 'Linterna recargable'],
            'Papelería' => ['Cuaderno A4', 'Bolígrafos azules (10 u.)', 'Rotuladores fluorescentes', 'Grapadora', 'Paquete de folios 500', 'Post-it (12 blocs)', 'Carpeta de anillas', 'Tijeras de oficina', 'Calculadora científica', 'Agenda 2027'],
        ];

        $n = 0;
        $ahora = now();
        $filas = [];

        foreach ($catalogo as $categoria => $nombres) {
            foreach ($nombres as $i => $nombre) {
                $n++;
                $filas[] = [
                    'nombre' => $nombre,
                    'sku' => sprintf('PRD-%04d', $n),
                    // Precio y stock deterministas para que el ejemplo sea reproducible.
                    'precio' => round(4.95 + (($n * 37) % 250) + ($i * 0.5), 2),
                    'stock' => ($n * 13) % 120,
                    'categoria' => $categoria,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }

        Producto::query()->upsert($filas, ['sku'], ['nombre', 'precio', 'stock', 'categoria', 'updated_at']);
    }
}
