<?php

declare(strict_types=1);

namespace PHPCensor\Security;

use PHPCensor\Common\Application\ConfigurationInterface;
use PHPCensor\Model\User;
use PHPCensor\Store\ProjectMemberStore;

use function array_search;
use function in_array;

/**
 * The single authorization check: what a user may do, globally or on one project, by role.
 */
class ProjectAuthorization
{
    public const string ROLE_VIEWER = 'viewer';
    public const string ROLE_DEVELOPER = 'developer';
    public const string ROLE_MAINTAINER = 'maintainer';
    public const string ROLE_ADMIN = 'admin';

    public const array ROLES = [self::ROLE_VIEWER, self::ROLE_DEVELOPER, self::ROLE_MAINTAINER, self::ROLE_ADMIN];

    public const string VIEW_BUILDS = 'view_builds';
    public const string RUN_BUILD = 'run_build';
    public const string CANCEL_OWN_BUILD = 'cancel_own_build';
    public const string CHANGE_PIPELINE = 'change_pipeline';
    public const string MANAGE_SECRETS = 'manage_secrets';
    public const string MANAGE_USERS = 'manage_users';
    public const string CONFIGURE_WORKERS = 'configure_workers';

    /**
     * Lowest role allowed for each operation.
     */
    public const array MINIMUM_ROLE = [
        self::VIEW_BUILDS => self::ROLE_VIEWER,
        self::RUN_BUILD => self::ROLE_DEVELOPER,
        self::CANCEL_OWN_BUILD => self::ROLE_DEVELOPER,
        self::CHANGE_PIPELINE => self::ROLE_MAINTAINER,
        self::MANAGE_SECRETS => self::ROLE_ADMIN,
        self::MANAGE_USERS => self::ROLE_ADMIN,
        self::CONFIGURE_WORKERS => self::ROLE_ADMIN,
    ];

    public function __construct(
        private readonly ProjectMemberStore $memberStore,
        private readonly string $defaultRole = self::ROLE_VIEWER,
    ) {
    }

    public static function create(ConfigurationInterface $configuration, ProjectMemberStore $memberStore): self
    {
        $defaultRole = (string) $configuration->get('php-censor.security.default_project_role', self::ROLE_VIEWER);

        return new self($memberStore, in_array($defaultRole, self::ROLES, true) ? $defaultRole : self::ROLE_VIEWER);
    }

    /**
     * Global administrators are admin everywhere; otherwise the project membership, or the default role.
     */
    public function roleFor(User $user, ?int $projectId): string
    {
        if ($user->getIsAdmin()) {
            return self::ROLE_ADMIN;
        }

        if (null === $projectId) {
            return self::ROLE_VIEWER;
        }

        return $this->memberStore->getRole($projectId, (int) $user->getId()) ?? $this->defaultRole;
    }

    public function roleForMissingMembership(): string
    {
        return $this->defaultRole;
    }

    public function can(?User $user, string $operation, ?int $projectId = null): bool
    {
        if (null === $user || !isset(self::MINIMUM_ROLE[$operation])) {
            return false;
        }

        return self::rank($this->roleFor($user, $projectId)) >= self::rank(self::MINIMUM_ROLE[$operation]);
    }

    private static function rank(string $role): int
    {
        $rank = array_search($role, self::ROLES, true);

        return false === $rank ? -1 : $rank;
    }
}
