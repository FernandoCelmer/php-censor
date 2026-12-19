<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Controller;

use Override;
use PHPCensor\Configuration;
use PHPCensor\Controller\SessionController;
use PHPCensor\DatabaseManager;
use PHPCensor\Helper\Lang;
use PHPCensor\Model\User;
use PHPCensor\Security\Authentication\Service;
use PHPCensor\Security\Authentication\UserProvider\Internal;
use PHPCensor\Security\CsrfTokenManager;
use PHPCensor\Security\LoginThrottle\LoginThrottle;
use PHPCensor\Security\SessionPolicy;
use PHPCensor\Store\UserStore;
use PHPCensor\StoreRegistry;
use PHPCensor\View;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Tests\PHPCensor\Security\LoginThrottle\InMemoryAttemptStorage;

use function json_encode;
use function password_hash;
use function str_replace;

/**
 * @internal
 */
class SessionControllerThrottleTest extends TestCase
{
    use ProphecyTrait;

    private Session $session;
    private StoreRegistry $storeRegistry;
    private Configuration $configuration;

    /** @var ObjectProphecy<UserStore> */
    private $userStore;

    private User $user;

    private LoginThrottle $throttle;

    private int $now = 1_000_000;

    #[Override]
    protected function setUp(): void
    {
        $this->configuration = new Configuration('');
        $databaseManager = $this
            ->getStubBuilder(DatabaseManager::class)
            ->setConstructorArgs([$this->configuration])
            ->getStub()
        ;
        $this->userStore = $this->prophesize(UserStore::class);
        $this->storeRegistry = $this
            ->getStubBuilder(StoreRegistry::class)
            ->setConstructorArgs([$databaseManager])
            ->getStub()
        ;
        $this->storeRegistry->method('get')->willReturn($this->userStore->reveal());

        Lang::init($this->configuration, $this->storeRegistry, 'en');

        $this->session = new Session(new MockArraySessionStorage());
        $this->session->start();
        $this->userStore->save(Argument::any())->willReturnArgument(0);

        $this->user = new User($this->storeRegistry);
        $this->user->setId(7);
        $this->user->setName('Jane');
        $this->user->setEmail('jane@example.com');
        $this->user->setProviderKey('internal');
        $this->user->setHash(password_hash('secret', \PASSWORD_DEFAULT));
        $this->user->setIsAdmin(false);

        $this->throttle = new LoginThrottle(new InMemoryAttemptStorage(), true, 900, 5, 20, 60, 900, fn (): int => $this->now);
    }

    private function controller(Request $request): SessionController
    {
        $throttle = $this->throttle;
        $controller = new class($this->configuration, $this->storeRegistry, $request, $this->session, $throttle) extends SessionController {
            public function __construct($configuration, $storeRegistry, $request, $session, private readonly LoginThrottle $throttle)
            {
                parent::__construct($configuration, $storeRegistry, $request, $session);
            }

            #[Override]
            public function init(): void
            {
                $this->userStore = $this->storeRegistry->get('User');
                $this->loginThrottle = $this->throttle;
                $this->auditLogger = new NullLogger();
                $this->authentication = new Service($this->configuration, $this->storeRegistry, [
                    'internal' => new Internal($this->storeRegistry, 'internal', ['type' => 'internal']),
                ]);
                $this->className = 'Session';
                $this->layout = new class('layoutSession') extends View {
                    #[Override]
                    public function render(): string
                    {
                        return (string) $this->content;
                    }
                };
            }
        };
        $controller->init();

        return $controller;
    }

    private function loginPost(string $password, string $email = 'jane@example.com'): Request
    {
        $token = new CsrfTokenManager($this->session)->getToken();

        $request = new Request([], [
            CsrfTokenManager::FIELD_NAME => $token,
            'email' => $email,
            'password' => $password,
        ]);
        $request->setMethod('POST');
        $request->server->set('REMOTE_ADDR', '203.0.113.9');

        return $request;
    }

    public function testRepeatedFailuresAnswer429WithRetryAfter(): void
    {
        $this->userStore->getByEmailOrName('jane@example.com')->willReturn($this->user);

        for ($i = 0; $i < 4; ++$i) {
            $response = $this->controller($this->loginPost('wrong'))->handleAction('login', []);
            $this->assertSame(200, $response->getStatusCode());
        }

        $response = $this->controller($this->loginPost('wrong'))->handleAction('login', []);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertSame('60', $response->headers->get('Retry-After'));
        $this->assertStringContainsString(Lang::get('login_throttled'), (string) $response->getContent());
    }

    public function testCorrectPasswordIsRefusedWhileLocked(): void
    {
        $this->userStore->getByEmailOrName('jane@example.com')->willReturn($this->user);

        for ($i = 0; $i < 5; ++$i) {
            $this->controller($this->loginPost('wrong'))->handleAction('login', []);
        }

        $response = $this->controller($this->loginPost('secret'))->handleAction('login', []);

        $this->assertSame(429, $response->getStatusCode());
        $this->assertNull($this->session->get('php-censor-user-id'));

        $this->now += 60;
        $response = $this->controller($this->loginPost('secret'))->handleAction('login', []);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(7, $this->session->get('php-censor-user-id'));
    }

    public function testKnownAndUnknownEmailsGetTheSameAnswers(): void
    {
        $this->userStore->getByEmailOrName('jane@example.com')->willReturn($this->user);
        $this->userStore->getByEmailOrName('ghost@example.com')->willReturn(null);
        $known = [];
        $unknown = [];

        for ($i = 0; $i < 6; ++$i) {
            $response = $this->controller($this->loginPost('wrong'))->handleAction('login', []);
            $known[] = [$response->getStatusCode(), $response->headers->get('Retry-After'), $response->getContent()];
        }

        for ($i = 0; $i < 6; ++$i) {
            $response = $this->controller($this->loginPost('wrong', 'ghost@example.com'))->handleAction('login', []);
            $unknown[] = [$response->getStatusCode(), $response->headers->get('Retry-After'), $response->getContent()];
        }

        $this->assertSame(
            str_replace('ghost@example.com', 'jane@example.com', (string) json_encode($unknown)),
            json_encode($known)
        );
    }

    public function testSuccessResetsTheCounter(): void
    {
        $this->userStore->getByEmailOrName('jane@example.com')->willReturn($this->user);

        for ($i = 0; $i < 4; ++$i) {
            $this->controller($this->loginPost('wrong'))->handleAction('login', []);
        }

        $this->controller($this->loginPost('secret'))->handleAction('login', []);
        $this->session->remove('php-censor-user-id');

        for ($i = 0; $i < 4; ++$i) {
            $response = $this->controller($this->loginPost('wrong'))->handleAction('login', []);
            $this->assertSame(200, $response->getStatusCode());
        }
    }

    public function testLoginRecordsTheSessionTimes(): void
    {
        $this->userStore->getByEmailOrName('jane@example.com')->willReturn($this->user);

        $this->controller($this->loginPost('secret'))->handleAction('login', []);

        $this->assertIsInt($this->session->get(SessionPolicy::AUTH_TIME_KEY));
        $this->assertIsInt($this->session->get(SessionPolicy::LAST_ACTIVITY_KEY));
    }
}
