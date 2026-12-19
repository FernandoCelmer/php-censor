<?php

declare(strict_types=1);

namespace Tests\PHPCensor\Helper;

use PHPCensor\Helper\BuildInterpolator;
use PHPCensor\Model\Build;
use PHPCensor\Model\Project;
use PHPCensor\Model\Secret;
use PHPCensor\Store\EnvironmentStore;
use PHPCensor\Store\SecretStore;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
class BuildInterpolatorSecretsPolicyTest extends TestCase
{
    private function interpolator(): BuildInterpolator
    {
        $secret = $this->createStub(Secret::class);
        $secret->method('getValue')->willReturn('the-value');

        $secretStore = $this->createStub(SecretStore::class);
        $secretStore->method('getByNames')->willReturn(['TOKEN' => $secret]);

        return new BuildInterpolator($this->createStub(EnvironmentStore::class), $secretStore);
    }

    private function build(?string $remoteReference): Build
    {
        $project = $this->createStub(Project::class);
        $project->method('getReference')->willReturn('acme/app');

        $build = $this->createStub(Build::class);
        $build->method('getProject')->willReturn($project);
        $build->method('getExtra')->willReturnCallback(static fn (?string $key = null): mixed => 'remote_reference' === $key ? $remoteReference : null);

        return $build;
    }

    public function testSecretsResolveForBuildsOfTheProjectRepository(): void
    {
        $interpolator = $this->interpolator();
        $interpolator->setupInterpolationVars($this->build('acme/app'), 'http://ci/', '1.0');

        $this->assertTrue($interpolator->areSecretsAllowed());
        $this->assertSame('the-value', $interpolator->interpolate('%SECRET:TOKEN%', true));
    }

    public function testSecretsResolveForPushBuilds(): void
    {
        $interpolator = $this->interpolator();
        $interpolator->setupInterpolationVars($this->build(null), 'http://ci/', '1.0');

        $this->assertSame('the-value', $interpolator->interpolate('%SECRET:TOKEN%', true));
    }

    public function testExternalPullRequestsGetNoSecretsByDefault(): void
    {
        $interpolator = $this->interpolator();
        $interpolator->setupInterpolationVars($this->build('stranger/app'), 'http://ci/', '1.0');

        $this->assertFalse($interpolator->areSecretsAllowed());
        $this->assertSame('%SECRET:TOKEN%', $interpolator->interpolate('%SECRET:TOKEN%', true));
    }

    public function testExternalPullRequestsCanBeAllowedExplicitly(): void
    {
        $interpolator = $this->interpolator();
        $interpolator->setupInterpolationVars($this->build('stranger/app'), 'http://ci/', '1.0', true);

        $this->assertSame('the-value', $interpolator->interpolate('%SECRET:TOKEN%', true));
    }
}
