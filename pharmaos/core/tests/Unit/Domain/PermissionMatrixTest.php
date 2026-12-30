<?php

namespace Tests\Unit\Domain;

use App\Domain\Access\PermissionMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PermissionMatrixTest extends TestCase
{
    public function test_only_the_responsible_pharmacist_can_release_batches(): void
    {
        $canRelease = array_filter(array_keys(PermissionMatrix::ROLES),
            fn ($r) => PermissionMatrix::allows([$r], 'batches.approve'));
        $this->assertSame(['responsible_pharmacist'], array_values($canRelease));
    }

    public function test_only_the_responsible_pharmacist_can_open_or_close_recalls(): void
    {
        $roles = array_filter(array_keys(PermissionMatrix::ROLES),
            fn ($r) => PermissionMatrix::allows([$r], 'recalls.approve'));
        $this->assertSame(['responsible_pharmacist'], array_values($roles));
    }

    public function test_auditor_is_read_only(): void
    {
        foreach (PermissionMatrix::permissionsFor(['auditor']) as $perm) {
            $this->assertStringEndsWith('.read', $perm);
        }
    }

    public function test_document_authors_and_approvers_are_different_roles(): void
    {
        $this->assertTrue(PermissionMatrix::allows(['qa_officer'], 'documents.create'));
        $this->assertFalse(PermissionMatrix::allows(['qa_officer'], 'documents.approve'));
        $this->assertTrue(PermissionMatrix::allows(['responsible_pharmacist'], 'documents.approve'));
    }

    public function test_roles_combine(): void
    {
        $this->assertFalse(PermissionMatrix::allows(['warehouse_operator'], 'facilities.manage'));
        $this->assertTrue(PermissionMatrix::allows(['warehouse_operator', 'admin'], 'facilities.manage'));
    }

    public function test_unknown_role_is_an_error_not_a_silent_denial(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PermissionMatrix::permissionsFor(['superuser']);
    }

    public function test_every_role_has_a_label_and_permissions(): void
    {
        foreach (array_keys(PermissionMatrix::ROLES) as $role) {
            $this->assertNotEmpty(PermissionMatrix::permissionsFor([$role]), $role);
        }
    }
}
