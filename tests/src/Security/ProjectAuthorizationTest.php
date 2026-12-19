<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Security;

use PHPCensor\ArrayConfiguration;
use PHPCensor\Model\User;
use PHPCensor\Security\ProjectAuthorization;
use PHPCensor\Store\ProjectMemberStore;
use PHPCensor\StoreRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class ProjectAuthorizationTest extends TestCase
{
    private const int PROJECT = 4;

    private function user(bool $globalAdmin = false): User
    {
        $user = new User($this->createStub(StoreRegistry::class));
        $user->setId(9);
        $user->setIsAdmin($globalAdmin);

        return $user;
    }

    private function authorization(?string $memberRole, string $defaultRole = ProjectAuthorization::ROLE_VIEWER): ProjectAuthorization
    {
        $store = $this->createStub(ProjectMemberStore::class);
        $store->method('getRole')->willReturn($memberRole);

        return new ProjectAuthorization($store, $defaultRole);
    }

    #[DataProvider('provideMatrixCellCases')]
    public function testMatrixCell(string $operation, string $role, bool $allowed): void
    {
        $user = $this->user(ProjectAuthorization::ROLE_ADMIN === $role);
        $authorization = $this->authorization(ProjectAuthorization::ROLE_ADMIN === $role ? null : $role);

        $this->assertSame($allowed, $authorization->can($user, $operation, self::PROJECT));
    }

    public static function provideMatrixCellCases(): iterable
    {
        $expected = [
            ProjectAuthorization::VIEW_BUILDS => ['viewer' => true, 'developer' => true, 'maintainer' => true, 'admin' => true],
            ProjectAuthorization::RUN_BUILD => ['viewer' => false, 'developer' => true, 'maintainer' => true, 'admin' => true],
            ProjectAuthorization::CANCEL_OWN_BUILD => ['viewer' => false, 'developer' => true, 'maintainer' => true, 'admin' => true],
            ProjectAuthorization::CHANGE_PIPELINE => ['viewer' => false, 'developer' => false, 'maintainer' => true, 'admin' => true],
            ProjectAuthorization::MANAGE_SECRETS => ['viewer' => false, 'developer' => false, 'maintainer' => false, 'admin' => true],
            ProjectAuthorization::MANAGE_USERS => ['viewer' => false, 'developer' => false, 'maintainer' => false, 'admin' => true],
            ProjectAuthorization::CONFIGURE_WORKERS => ['viewer' => false, 'developer' => false, 'maintainer' => false, 'admin' => true],
        ];

        foreach ($expected as $operation => $roles) {
            foreach ($roles as $role => $allowed) {
                yield $operation . ' as ' . $role => [$operation, $role, $allowed];
            }
        }
    }

    public function testProjectAdminRoleIsAdminOnThatProjectOnly(): void
    {
        $authorization = $this->authorization(ProjectAuthorization::ROLE_ADMIN);
        $user = $this->user();

        $this->assertTrue($authorization->can($user, ProjectAuthorization::CHANGE_PIPELINE, self::PROJECT));
        $this->assertFalse($authorization->can($user, ProjectAuthorization::MANAGE_USERS));
        $this->assertFalse($authorization->can($user, ProjectAuthorization::MANAGE_SECRETS));
    }

    public function testMissingMembershipFallsBackToTheDefaultRole(): void
    {
        $user = $this->user();

        $this->assertTrue($this->authorization(null)->can($user, ProjectAuthorization::VIEW_BUILDS, self::PROJECT));
        $this->assertFalse($this->authorization(null)->can($user, ProjectAuthorization::RUN_BUILD, self::PROJECT));
        $this->assertTrue($this->authorization(null, ProjectAuthorization::ROLE_DEVELOPER)->can($user, ProjectAuthorization::RUN_BUILD, self::PROJECT));
    }

    public function testAnonymousAndUnknownOperationsAreRefused(): void
    {
        $this->assertFalse($this->authorization('admin')->can(null, ProjectAuthorization::VIEW_BUILDS, self::PROJECT));
        $this->assertFalse($this->authorization('admin')->can($this->user(true), 'drop_database', self::PROJECT));
    }

    public function testInvalidConfiguredDefaultRoleIsViewer(): void
    {
        $store = $this->createStub(ProjectMemberStore::class);
        $configuration = new ArrayConfiguration(['php-censor' => ['security' => ['default_project_role' => 'owner']]]);

        $this->assertSame(ProjectAuthorization::ROLE_VIEWER, ProjectAuthorization::create($configuration, $store)->roleForMissingMembership());
    }
}
