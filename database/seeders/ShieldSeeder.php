<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ShieldSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $resourcePrefixes = config('filament-shield.permission_prefixes.resource', [
            'view',
            'view_any',
            'create',
            'update',
            'restore',
            'restore_any',
            'replicate',
            'reorder',
            'delete',
            'delete_any',
            'force_delete',
            'force_delete_any',
        ]);

        $resources = [
            'inventory',
            'products',
            'purchases',
            'sales',
            'suppliers',
            'users',
        ];

        $rolePermissions = [
            'view_role',
            'view_any_role',
            'create_role',
            'update_role',
            'delete_role',
            'delete_any_role',
        ];

        $widgetPermissions = [
            'widget_InventoryActionStatsOverview',
            'widget_SalesTrendChartWidget',
            'widget_SupplierPurchasesDistributionChartWidget',
            'widget_LowStockAlertWidget',
            'widget_ImmobilizedStockWidget',
            'widget_HighRotationProductsWidget',
        ];

        $allPermissions = array_merge($rolePermissions, $widgetPermissions);

        foreach ($resources as $resource) {
            foreach ($resourcePrefixes as $prefix) {
                $allPermissions[] = "{$prefix}_{$resource}";
            }
        }

        Permission::where('name', 'widget_TopSellingProductsWidget')->delete();

        foreach ($allPermissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $superAdminName = config('filament-shield.super_admin.name', 'super_admin');
        $superAdminRole = Role::firstOrCreate([
            'name' => $superAdminName,
            'guard_name' => 'web',
        ]);

        $vendedorRole = Role::firstOrCreate([
            'name' => 'vendedor',
            'guard_name' => 'web',
        ]);
        $vendedorRole->syncPermissions([
            'view_any_products',
            'view_products',
            'view_any_inventory',
            'view_inventory',
            'view_any_sales',
            'view_sales',
            'create_sales',
            'widget_InventoryActionStatsOverview',
            'widget_SalesTrendChartWidget',
            'widget_HighRotationProductsWidget',
        ]);

        $almaceneroRole = Role::firstOrCreate([
            'name' => 'almacenero',
            'guard_name' => 'web',
        ]);
        $almaceneroRole->syncPermissions([
            'view_any_products',
            'view_products',
            'create_products',
            'update_products',
            'view_any_suppliers',
            'view_suppliers',
            'create_suppliers',
            'update_suppliers',
            'view_any_inventory',
            'view_inventory',
            'create_inventory',
            'update_inventory',
            'view_any_purchases',
            'view_purchases',
            'create_purchases',
            'update_purchases',
            'widget_InventoryActionStatsOverview',
            'widget_SalesTrendChartWidget',
            'widget_SupplierPurchasesDistributionChartWidget',
            'widget_LowStockAlertWidget',
            'widget_ImmobilizedStockWidget',
            'widget_HighRotationProductsWidget',
        ]);

        foreach (['admin@example.com', 'test@example.com'] as $email) {
            $user = User::where('email', $email)->first();

            if ($user && ! $user->hasRole($superAdminRole)) {
                $user->assignRole($superAdminRole);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
