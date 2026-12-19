<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Controller;

use Override;
use PHPCensor\Configuration;
use PHPCensor\Controller\AuditLogController;
use PHPCensor\DatabaseManager;
use PHPCensor\Exception\HttpException\ForbiddenException;
use PHPCensor\Helper\Lang;
use PHPCensor\Model\User;
use PHPCensor\Store\AuditLogStore;
use PHPCensor\Store\UserStore;
use PHPCensor\StoreRegistry;
use PHPCensor\View;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * @internal
 */
class AuditLogControllerTest extends TestCase
{
    private Configuration $configuration;

    private StoreRegistry $storeRegistry;

    private AuditLogStore $auditStore;

    private User $user;

    #[Override]
    protected function setUp(): void
    {
        $this->configuration = new Configuration('');
        $databaseManager = $this->getStubBuilder(DatabaseManager::class)->setConstructorArgs([$this->configuration])->getStub();
        $this->storeRegistry = $this->getStubBuilder(StoreRegistry::class)->setConstructorArgs([$databaseManager])->getStub();

        $this->user = new User($this->storeRegistry);
        $this->user->setId(5);
        $this->user->setName('Jane');

        $userStore = $this->createStub(UserStore::class);
        $userStore->method('getById')->willReturn($this->user);

        $this->auditStore = $this->createMock(AuditLogStore::class);
        $this->storeRegistry->method('get')->willReturnCallback(fn (string $name): object => 'AuditLog' === $name ? $this->auditStore : $userStore);

        Lang::init($this->configuration, $this->storeRegistry, 'en');
    }

    private function controller(Request $request): AuditLogController
    {
        $session = new Session(new MockArraySessionStorage());
        $session->set('php-censor-user-id', 5);

        $controller = new class($this->configuration, $this->storeRegistry, $request, $session) extends AuditLogController {
            #[Override]
            public function init(): void
            {
                $this->layout = new class('layout') extends View {
                    #[Override]
                    public function render(): string
                    {
                        return (string) $this->content;
                    }
                };
                $this->view = new View('AuditLog/index');
            }
        };
        $controller->init();

        return $controller;
    }

    public function testNonAdminsAreRefused(): void
    {
        $this->user->setIsAdmin(false);
        $this->auditStore->expects($this->never())->method('search');

        $this->expectException(ForbiddenException::class);

        $this->controller(new Request())->index();
    }

    public function testAdminsSeeTheFilteredPage(): void
    {
        $this->user->setIsAdmin(true);
        $this->auditStore
            ->expects($this->once())
            ->method('search')
            ->with(['event' => 'auth.login_failed', 'result' => '', 'project_id' => '', 'actor' => ''], 50, 50)
            ->willReturn(['items' => [[
                'create_date' => '2026-12-19 10:00:00',
                'event' => 'auth.login_failed',
                'result' => 'failure',
                'actor' => 'system',
                'project_id' => null,
                'ip' => '203.0.113.5',
                'request_id' => 'abc',
                'detail' => '{"login":"<script>"}',
            ]], 'count' => 120])
        ;

        $html = $this->controller(new Request(['event' => 'auth.login_failed', 'result' => 'bogus', 'page' => '2']))->index();

        $this->assertStringContainsString('203.0.113.5', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('class="pagination"', $html);
    }
}
