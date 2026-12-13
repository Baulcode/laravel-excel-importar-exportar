<?php

namespace Database\Factories;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => ucfirst($this->faker->words(3, true)),
            'sku' => strtoupper($this->faker->unique()->bothify('SKU-####-??')),
            'precio' => $this->faker->randomFloat(2, 1, 999),
            'stock' => $this->faker->numberBetween(0, 500),
            'categoria' => $this->faker->randomElement(['Electrónica', 'Oficina', 'Hogar', 'Ferretería', 'Papelería']),
        ];
    }
}
