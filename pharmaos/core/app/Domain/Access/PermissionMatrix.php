<?php

namespace App\Domain\Access;

use InvalidArgumentException;

/**
 * Roles → permissions, transcribed from docs/pharmaos/05-ROLES-PERMISSIONS.md §2.
 *
 * Kept in code, not in editable tables: under GMP a permission change is a change-control item
 * that goes through review and a release, not an admin screen.
 *
 * Levels: R read · C read + create/edit drafts · A read + approve/sign · F all of R, C, A + manage.
 * Permission codes are "<resource>.<action>" with action in read|create|approve|manage.
 * Data rows are further limited to the user's organisation by RLS, so partner roles see only their own.
 */
final class PermissionMatrix
{
    public const ROLES = [
        'exec' => 'Owner / Executive',
        'admin' => 'System admin',
        'responsible_pharmacist' => 'Responsible pharmacist / QA head',
        'qa_officer' => 'QA officer',
        'regulatory' => 'Regulatory affairs',
        'planner' => 'Demand / planning analyst',
        'procurement' => 'Procurement officer',
        'warehouse_supervisor' => 'Warehouse supervisor',
        'warehouse_operator' => 'Warehouse operator',
        'sales' => 'Sales / account manager',
        'finance' => 'Finance',
        'manufacturer_partner' => 'Partner manufacturer user',
        'supplier_user' => 'Supplier user',
        'buyer_user' => 'Buyer user',
        'auditor' => 'Auditor (read-only, time-boxed)',
    ];

    /** @var array<string, array<string, string>> role => resource => level */
    private const MATRIX = [
        'exec' => [
            'organisation' => 'R', 'members' => 'R', 'facilities' => 'R', 'audit' => 'R', 'documents' => 'R',
            'products' => 'R', 'registrations' => 'R', 'demand' => 'R', 'recommendations' => 'A', 'plans' => 'A',
            'production_orders' => 'A', 'deviations' => 'R', 'complaints' => 'R', 'recalls' => 'R', 'suppliers' => 'R',
            'rfqs' => 'R', 'purchase_orders' => 'A', 'stock' => 'R', 'buyers' => 'R', 'sales_orders' => 'R',
            'invoices' => 'R', 'finance_reports' => 'F', 'equipment' => 'R', 'telemetry' => 'R',
        ],
        'admin' => [
            'organisation' => 'F', 'members' => 'F', 'facilities' => 'F', 'audit' => 'R',
        ],
        'responsible_pharmacist' => [
            'organisation' => 'R', 'members' => 'R', 'facilities' => 'R', 'audit' => 'R', 'documents' => 'A',
            'products' => 'A', 'registrations' => 'R', 'demand' => 'R', 'recommendations' => 'A', 'plans' => 'A',
            'production_orders' => 'A', 'batch_documents' => 'R', 'batches' => 'A', 'deviations' => 'A',
            'complaints' => 'A', 'recalls' => 'A', 'suppliers' => 'A', 'stock' => 'R', 'buyers' => 'R',
            'sales_orders' => 'R', 'equipment' => 'R', 'telemetry' => 'R',
        ],
        'qa_officer' => [
            'facilities' => 'R', 'audit' => 'R', 'documents' => 'C', 'products' => 'C', 'registrations' => 'R',
            'plans' => 'R', 'production_orders' => 'R', 'batch_documents' => 'C', 'batches' => 'R',
            'deviations' => 'C', 'complaints' => 'C', 'recalls' => 'C', 'suppliers' => 'C', 'goods_receipts' => 'R',
            'stock' => 'R', 'equipment' => 'R', 'telemetry' => 'R',
        ],
        'regulatory' => [
            'facilities' => 'R', 'audit' => 'R', 'documents' => 'C', 'products' => 'C', 'registrations' => 'F',
            'plans' => 'R', 'deviations' => 'R', 'complaints' => 'R', 'recalls' => 'R', 'buyers' => 'R',
        ],
        'planner' => [
            'facilities' => 'R', 'documents' => 'R', 'products' => 'R', 'registrations' => 'R', 'demand' => 'F',
            'recommendations' => 'A', 'plans' => 'C', 'production_orders' => 'C', 'stock' => 'R',
            'sales_orders' => 'R', 'finance_reports' => 'R', 'equipment' => 'R',
        ],
        'procurement' => [
            'facilities' => 'R', 'documents' => 'R', 'products' => 'R', 'demand' => 'R', 'recommendations' => 'A',
            'suppliers' => 'C', 'rfqs' => 'C', 'purchase_orders' => 'C', 'goods_receipts' => 'R', 'stock' => 'R',
            'equipment' => 'C',
        ],
        'warehouse_supervisor' => [
            'facilities' => 'R', 'documents' => 'R', 'products' => 'R', 'demand' => 'R', 'recommendations' => 'A',
            'batches' => 'R', 'deviations' => 'C', 'recalls' => 'R', 'goods_receipts' => 'F', 'stock' => 'F',
            'sales_orders' => 'F',
        ],
        'warehouse_operator' => [
            'facilities' => 'R', 'documents' => 'R', 'deviations' => 'C', 'goods_receipts' => 'C', 'stock' => 'C',
            'sales_orders' => 'C',
        ],
        'sales' => [
            'facilities' => 'R', 'products' => 'R', 'registrations' => 'R', 'demand' => 'R', 'recommendations' => 'A',
            'plans' => 'R', 'deviations' => 'C', 'complaints' => 'C', 'recalls' => 'R', 'stock' => 'R',
            'buyers' => 'F', 'sales_orders' => 'F', 'invoices' => 'R', 'finance_reports' => 'R',
        ],
        'finance' => [
            'facilities' => 'R', 'audit' => 'R', 'products' => 'R', 'demand' => 'R', 'plans' => 'A',
            'production_orders' => 'R', 'rfqs' => 'R', 'purchase_orders' => 'A', 'stock' => 'R', 'buyers' => 'A',
            'sales_orders' => 'R', 'invoices' => 'F', 'finance_reports' => 'F', 'equipment' => 'R',
        ],
        'manufacturer_partner' => [
            'members' => 'F', 'documents' => 'R', 'products' => 'R', 'production_orders' => 'C',
            'batch_documents' => 'C', 'deviations' => 'C', 'complaints' => 'R', 'recalls' => 'R', 'invoices' => 'R',
        ],
        'supplier_user' => [
            'members' => 'F', 'suppliers' => 'C', 'rfqs' => 'C', 'purchase_orders' => 'R', 'equipment' => 'C',
            'invoices' => 'R',
        ],
        'buyer_user' => [
            'members' => 'F', 'products' => 'R', 'registrations' => 'C', 'complaints' => 'C', 'recalls' => 'R',
            'buyers' => 'C', 'sales_orders' => 'C', 'invoices' => 'R',
        ],
        'auditor' => [
            'audit' => 'R', 'documents' => 'R', 'products' => 'R', 'registrations' => 'R', 'recommendations' => 'R',
            'plans' => 'R', 'production_orders' => 'R', 'batch_documents' => 'R', 'batches' => 'R',
            'deviations' => 'R', 'complaints' => 'R', 'recalls' => 'R', 'suppliers' => 'R', 'purchase_orders' => 'R',
            'goods_receipts' => 'R', 'stock' => 'R', 'sales_orders' => 'R', 'invoices' => 'R', 'equipment' => 'R',
            'telemetry' => 'R',
        ],
    ];

    private const LEVEL_ACTIONS = [
        'R' => ['read'],
        'C' => ['read', 'create'],
        'A' => ['read', 'approve'],
        'F' => ['read', 'create', 'approve', 'manage'],
    ];

    public static function assertRole(string $role): void
    {
        if (! isset(self::ROLES[$role])) {
            throw new InvalidArgumentException("Unknown role: {$role}");
        }
    }

    /** @param list<string> $roles @return list<string> */
    public static function permissionsFor(array $roles): array
    {
        $perms = [];
        foreach ($roles as $role) {
            self::assertRole($role);
            foreach (self::MATRIX[$role] ?? [] as $resource => $level) {
                foreach (self::LEVEL_ACTIONS[$level] as $action) {
                    $perms["{$resource}.{$action}"] = true;
                }
            }
        }
        $list = array_keys($perms);
        sort($list);

        return $list;
    }

    /** @param list<string> $roles */
    public static function allows(array $roles, string $permission): bool
    {
        return in_array($permission, self::permissionsFor($roles), true);
    }
}
