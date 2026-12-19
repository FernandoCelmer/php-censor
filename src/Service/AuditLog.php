<?php

declare(strict_types=1);

namespace PHPCensor\Service;

use DateTime;
use PHPCensor\Logging\SecretMasker;
use PHPCensor\Model\User;
use PHPCensor\Security\ClientIpResolver;
use PHPCensor\StoreRegistry;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

use function bin2hex;
use function error_log;
use function is_array;
use function is_scalar;
use function is_string;
use function json_encode;
use function mb_substr;
use function preg_match;
use function random_bytes;
use function sprintf;

/**
 * Records sensitive operations in the audit_log table, independent of build logs. Recording never breaks the operation.
 */
class AuditLog
{
    public const string AUTH_LOGIN = 'auth.login';
    public const string AUTH_LOGIN_FAILED = 'auth.login_failed';
    public const string AUTH_LOGOUT = 'auth.logout';
    public const string PROJECT_CREATED = 'project.created';
    public const string PROJECT_DELETED = 'project.deleted';
    public const string PIPELINE_UPDATED = 'pipeline.updated';
    public const string BUILD_TRIGGERED = 'build.triggered';
    public const string BUILD_CANCELLED = 'build.cancelled';
    public const string SECRET_CREATED = 'secret.created';
    public const string SECRET_UPDATED = 'secret.updated';
    public const string SECRET_DELETED = 'secret.deleted';
    public const string PERMISSION_CHANGED = 'permission.changed';
    public const string WORKER_REGISTERED = 'worker.registered';
    public const string TOKEN_REVOKED = 'token.revoked';

    public const array EVENTS = [
        self::AUTH_LOGIN,
        self::AUTH_LOGIN_FAILED,
        self::AUTH_LOGOUT,
        self::PROJECT_CREATED,
        self::PROJECT_DELETED,
        self::PIPELINE_UPDATED,
        self::BUILD_TRIGGERED,
        self::BUILD_CANCELLED,
        self::SECRET_CREATED,
        self::SECRET_UPDATED,
        self::SECRET_DELETED,
        self::PERMISSION_CHANGED,
        self::WORKER_REGISTERED,
        self::TOKEN_REVOKED,
    ];

    public const string RESULT_SUCCESS = 'success';
    public const string RESULT_FAILURE = 'failure';

    public const string ACTOR_SYSTEM = 'system';
    public const string ACTOR_CONSOLE = 'console';
    public const string ACTOR_WEBHOOK = 'webhook';

    public const string REDACTED = '[REDACTED]';

    private const string SENSITIVE_KEY_PATTERN = '/secret|token|password|passwd|value|key|hash|cookie|authorization|signature/i';
    private const int MAX_DETAIL_LENGTH = 500;

    private ?string $requestId = null;

    private ?string $ip = null;

    public function __construct(private readonly StoreRegistry $storeRegistry)
    {
    }

    public function withRequest(Request $request, ClientIpResolver $ipResolver): self
    {
        $this->ip = $ipResolver->resolve($request);
        $header = (string) $request->headers->get('X-Request-Id', '');
        $this->requestId = 1 === preg_match('/^[A-Za-z0-9._-]{1,64}$/', $header) ? $header : bin2hex(random_bytes(8));

        return $this;
    }

    public function record(
        string $event,
        string $result = self::RESULT_SUCCESS,
        ?User $user = null,
        ?int $projectId = null,
        array $detail = [],
        string $actor = self::ACTOR_SYSTEM,
    ): void {
        try {
            $this->storeRegistry->get('AuditLog')->insert([
                'actor_user_id' => $user?->getId(),
                'actor' => null !== $user ? (string) $user->getName() : $actor,
                'project_id' => $projectId,
                'event' => $event,
                'result' => $result,
                'ip' => $this->ip,
                'request_id' => $this->requestId,
                'detail' => [] === $detail ? null : (string) json_encode(self::redact($detail)),
                'create_date' => new DateTime()->format('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            error_log(sprintf('Unable to record audit event "%s": %s', $event, $exception->getMessage()));
        }
    }

    /**
     * Replaces values under sensitive keys and truncates long strings.
     */
    public static function redact(array $detail): array
    {
        $redacted = [];

        foreach ($detail as $key => $value) {
            if (1 === preg_match(self::SENSITIVE_KEY_PATTERN, (string) $key)) {
                $redacted[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $redacted[$key] = self::redact($value);

                continue;
            }

            if (is_string($value)) {
                $redacted[$key] = mb_substr(SecretMasker::mask($value), 0, self::MAX_DETAIL_LENGTH);

                continue;
            }

            $redacted[$key] = is_scalar($value) ? $value : null;
        }

        return $redacted;
    }
}
