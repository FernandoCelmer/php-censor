<?php

declare(strict_types=1);

namespace PHPCensor\Controller;

use DateTimeImmutable;
use Override;
use PHPCensor\BuildFactory;
use PHPCensor\Helper\Lang;
use PHPCensor\Model\Build;
use PHPCensor\Model\Project;
use PHPCensor\Service\DashboardService;
use PHPCensor\Store\BuildStore;
use PHPCensor\Store\ProjectStore;
use PHPCensor\View;
use PHPCensor\WebController;
use Symfony\Component\HttpFoundation\Response;

use function array_map;
use function array_slice;
use function count;
use function http_build_query;

/**
 * @author Dmitry Khomutov <poisoncorpsee@gmail.com>
 */
class HomeController extends WebController
{
    public string $layoutName = 'layout';

    protected ProjectStore $projectStore;

    protected DashboardService $dashboardService;

    protected BuildFactory $buildFactory;

    /**
     * @var Project[]|null
     */
    private ?array $projectList = null;

    #[Override]
    public function init(): void
    {
        parent::init();

        $this->projectStore = $this->storeRegistry->get('Project');

        /** @var BuildStore $buildStore */
        $buildStore = $this->storeRegistry->get('Build');
        $this->dashboardService = new DashboardService($buildStore);
        $this->buildFactory = new BuildFactory($this->configuration, $this->storeRegistry);
    }

    /**
     * Display the dashboard.
     */
    public function index(): string
    {
        $this->layout->title = Lang::get('dashboard');

        $projects = $this->projects();
        $filters = DashboardService::filters($projects, $this->getParam('project'), $this->getParam('status'));
        $isAdmin = $this->currentUserIsAdmin();

        $actions = new View('Home/actions');
        $actions->isAdmin = $isAdmin;
        $this->layout->actions = $actions->render();

        $this->view->projects = $projects;
        $this->view->filters = $filters;
        $this->view->projectsHtml = $this->renderProjects($projects, $isAdmin);
        $this->view->buildsHtml = $this->renderBuilds($filters);

        return $this->view->render();
    }

    /**
     * Return the project rows fragment.
     */
    public function ajaxProjects(): Response
    {
        $response = new Response();
        $response->setContent($this->renderProjects($this->projects(), $this->currentUserIsAdmin()));

        return $response;
    }

    /**
     * Return the latest builds fragment for the selected filters.
     */
    public function ajaxBuilds(): Response
    {
        $filters = DashboardService::filters($this->projects(), $this->getParam('project'), $this->getParam('status'));

        $response = new Response();
        $response->setContent($this->renderBuilds($filters));

        return $response;
    }

    /**
     * Display the full build history with the dashboard filters.
     */
    public function history(): string
    {
        $this->layout->title = Lang::get('dash_latest_builds');

        $projects = $this->projects();
        $filters = DashboardService::filters($projects, $this->getParam('project'), $this->getParam('status'));
        $page = max(1, (int) $this->getParam('page', 1));
        $perPage = 50;
        $builds = $this->dashboardService->timeline($filters['projectIds'], $filters['status'], $perPage + 1, ($page - 1) * $perPage);
        $query = $this->filterQuery($filters);

        $filtersView = new View('Home/filters');
        $filtersView->projects = $projects;
        $filtersView->filters = $filters;
        $this->layout->actions = $filtersView->render();

        $this->view->buildsHtml = $this->renderTimeline(array_slice($builds, 0, $perPage), $filters, $this->currentUserIsAdmin());
        $this->view->previousUrl = $page > 1 ? APP_URL . 'home/history?' . http_build_query($query + ['page' => $page - 1]) : '';
        $this->view->nextUrl = count($builds) > $perPage ? APP_URL . 'home/history?' . http_build_query($query + ['page' => $page + 1]) : '';

        return $this->view->render();
    }

    /**
     * @return Project[]
     */
    protected function projects(): array
    {
        $this->projectList ??= $this->projectStore->getAll('read', false)['items'];

        return $this->projectList;
    }

    /**
     * @param Project[] $projects
     */
    protected function renderProjects(array $projects, bool $isAdmin): string
    {
        $view = new View('Home/projects');
        $view->rows = $this->dashboardService->projectRows($projects);
        $view->isAdmin = $isAdmin;

        return $view->render();
    }

    /**
     * @param array{projectIds: int[], projectId: int|null, status: int|null} $filters
     */
    protected function renderBuilds(array $filters): string
    {
        $builds = $this->dashboardService->timeline($filters['projectIds'], $filters['status']);
        $query = $this->filterQuery($filters);

        return $this->renderTimeline($builds, $filters, APP_URL . 'home/history' . ([] === $query ? '' : '?' . http_build_query($query)));
    }

    /**
     * @param Build[]                                                         $builds
     * @param array{projectIds: int[], projectId: int|null, status: int|null} $filters
     */
    protected function renderTimeline(array $builds, array $filters, string $footerUrl): string
    {
        $titles = [];

        foreach ($this->projects() as $project) {
            $titles[(int) $project->getId()] = (string) $project->getTitle();
        }

        $view = new View('Home/builds');
        $view->groups = DashboardService::groupByDay(array_map($this->buildFactory->getBuild(...), $builds), new DateTimeImmutable());
        $view->titles = $titles;
        $view->user = $this->getUser();
        $view->hasFilters = null !== $filters['projectId'] || null !== $filters['status'];
        $view->footerUrl = $footerUrl;

        return $view->render();
    }

    /**
     * @param array{projectIds: int[], projectId: int|null, status: int|null} $filters
     *
     * @return array<string, int|string>
     */
    protected function filterQuery(array $filters): array
    {
        $query = [];

        if (null !== $filters['projectId']) {
            $query['project'] = $filters['projectId'];
        }

        if (null !== $filters['status']) {
            $query['status'] = DashboardService::statusKey($filters['status']);
        }

        return $query;
    }
}
