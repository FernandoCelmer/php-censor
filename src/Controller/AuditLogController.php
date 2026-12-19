<?php

declare(strict_types=1);

namespace PHPCensor\Controller;

use JasonGrimes\Paginator;
use PHPCensor\Exception\HttpException;
use PHPCensor\Helper\Lang;
use PHPCensor\Service\AuditLog;
use PHPCensor\Store\AuditLogStore;
use PHPCensor\WebController;

use function array_filter;
use function array_merge;
use function http_build_query;
use function in_array;
use function max;
use function str_replace;

/**
 * Read-only list of the audit log, for administrators.
 */
class AuditLogController extends WebController
{
    public const int PER_PAGE = 50;

    public string $layoutName = 'layout';

    /**
     * @throws HttpException
     */
    public function index(): string
    {
        $this->requireAdmin();

        $filters = $this->filters();
        $page = max(1, (int) $this->getParam('page', 1));

        /** @var AuditLogStore $store */
        $store = $this->storeRegistry->get('AuditLog');
        $entries = $store->search($filters, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        $urlPattern = APP_URL . 'audit-log?' . str_replace(
            '%28%3Anum%29',
            '(:num)',
            http_build_query(array_merge(array_filter($filters, static fn ($value): bool => '' !== $value), ['page' => '(:num)']))
        );

        $this->layout->title = Lang::get('audit_log');
        $this->setBreadcrumb([
            ['label' => Lang::get('dashboard'), 'url' => APP_URL],
            ['label' => Lang::get('audit_log'), 'url' => null],
        ]);

        $this->view->entries = $entries['items'];
        $this->view->total = $entries['count'];
        $this->view->filters = $filters;
        $this->view->events = AuditLog::EVENTS;
        $this->view->paginator = new Paginator($entries['count'], self::PER_PAGE, $page, $urlPattern);

        return $this->view->render();
    }

    /**
     * @return array{event: string, result: string, project_id: int|string, actor: string}
     */
    private function filters(): array
    {
        $event = (string) $this->getParam('event', '');
        $result = (string) $this->getParam('result', '');
        $projectId = (int) $this->getParam('project_id', 0);

        return [
            'event' => in_array($event, AuditLog::EVENTS, true) ? $event : '',
            'result' => in_array($result, [AuditLog::RESULT_SUCCESS, AuditLog::RESULT_FAILURE], true) ? $result : '',
            'project_id' => $projectId > 0 ? $projectId : '',
            'actor' => (string) $this->getParam('actor', ''),
        ];
    }
}
