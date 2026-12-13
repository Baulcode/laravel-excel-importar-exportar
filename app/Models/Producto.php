<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Producto extends Model
{
    use HasFactory;

    protected $table = 'productos';

    protected $fillable = ['nombre', 'sku', 'precio', 'stock', 'categoria'];

    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'stock' => 'integer',
        ];
    }

    /**
     * Filtros compartidos por el listado y por la exportación,
     * para que lo que se descarga sea exactamente lo que se ve.
     */
    public function scopeFiltrar(Builder $query, ?string $categoria, ?string $buscar): Builder
    {
        return $query
            ->when($categoria, fn (Builder $q) => $q->where('categoria', $categoria))
            ->when($buscar, function (Builder $q) use ($buscar) {
                $q->where(function (Builder $q) use ($buscar) {
                    $q->where('nombre', 'like', "%{$buscar}%")
                        ->orWhere('sku', 'like', "%{$buscar}%");
                });
            });
    }

    /** Lista de categorías existentes, para el desplegable de filtros. */
    public static function categorias(): array
    {
        return static::query()->distinct()->orderBy('categoria')->pluck('categoria')->all();
    }
}
