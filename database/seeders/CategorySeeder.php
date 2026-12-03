<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            // Expense Categories
            ['name' => 'Food', 'type' => 'expense', 'icon' => 'bi-cup-hot', 'color' => '#ef4444'],
            ['name' => 'Transport', 'type' => 'expense', 'icon' => 'bi-car-front', 'color' => '#3b82f6'],
            ['name' => 'Shopping', 'type' => 'expense', 'icon' => 'bi-bag', 'color' => '#8b5cf6'],
            ['name' => 'Bills', 'type' => 'expense', 'icon' => 'bi-receipt', 'color' => '#f59e0b'],
            ['name' => 'Healthcare', 'type' => 'expense', 'icon' => 'bi-heart-pulse', 'color' => '#ec4899'],
            ['name' => 'Entertainment', 'type' => 'expense', 'icon' => 'bi-controller', 'color' => '#06b6d4'],
            ['name' => 'Education', 'type' => 'expense', 'icon' => 'bi-book', 'color' => '#6366f1'],
            ['name' => 'Other Expense', 'type' => 'expense', 'icon' => 'bi-tag', 'color' => '#64748b'],

            // Income Categories
            ['name' => 'Salary', 'type' => 'income', 'icon' => 'bi-cash-stack', 'color' => '#10b981'],
            ['name' => 'Business', 'type' => 'income', 'icon' => 'bi-briefcase', 'color' => '#0ea5e9'],
            ['name' => 'Investment', 'type' => 'income', 'icon' => 'bi-graph-up-arrow', 'color' => '#14b8a6'],
            ['name' => 'Gift', 'type' => 'income', 'icon' => 'bi-gift', 'color' => '#f97316'],
            ['name' => 'Other Income', 'type' => 'income', 'icon' => 'bi-plus-circle', 'color' => '#22c55e'],
        ];

        $now = now();

        foreach ($categories as $category) {
            DB::table('categories')->updateOrInsert(
                [
                    'name' => $category['name'],
                    'type' => $category['type'],
                    'family_id' => null,
                ],
                [
                    'icon' => $category['icon'],
                    'color' => $category['color'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}
