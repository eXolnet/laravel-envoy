<?php

namespace Exolnet\Envoy\Tests\Unit;

use Exolnet\Envoy\Console\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

class ApplicationTest extends TestCase
{
    public static function provideArgumentsWithPath(): array
    {
        return [
            'run'            => [['exolnet-envoy', 'run', 'deploy', '--env=staging']],
            'tasks'          => [['exolnet-envoy', 'tasks']],
            'abbreviation'   => [['exolnet-envoy', 'task']],
            'global options' => [['exolnet-envoy', '--ansi', 'run', 'deploy']],
        ];
    }

    #[DataProvider('provideArgumentsWithPath')]
    public function testWithDefaultPathAddsThePath(array $argv)
    {
        $result = (new Application())->withDefaultPath($argv, '/template/Envoy.blade.php');

        $this->assertSame([...$argv, '--path=/template/Envoy.blade.php'], $result);
    }

    public static function provideArgumentsWithoutPath(): array
    {
        return [
            'path given'           => [['exolnet-envoy', 'run', 'deploy', '--path=Other.blade.php']],
            'path given separated' => [['exolnet-envoy', 'tasks', '--path', 'Other.blade.php']],
            'no command'           => [['exolnet-envoy']],
            'list'                 => [['exolnet-envoy', 'list']],
            'help'                 => [['exolnet-envoy', 'help', 'run']],
            'unknown command'      => [['exolnet-envoy', 'unknown']],
            'ssh'                  => [['exolnet-envoy', 'ssh', '--env=production']],
        ];
    }

    #[DataProvider('provideArgumentsWithoutPath')]
    public function testWithDefaultPathKeepsTheArguments(array $argv)
    {
        $this->assertSame($argv, (new Application())->withDefaultPath($argv, '/template/Envoy.blade.php'));
    }

    public function testDefaultPathIsThisPackageEnvoyFile()
    {
        $this->assertSame($this->getEnvoyPath(), realpath(Application::envoyPath()));
    }

    public function testBinListsTheProjectTasksWithTheTemplateTasks()
    {
        $process = $this->runBin(['tasks', '--env=production']);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString('deploy:check', $process->getOutput());
        $this->assertStringContainsString('project:hello', $process->getOutput());
        $this->assertStringContainsString('rollback', $process->getOutput());
    }

    public function testBinRunsTheProjectOverride()
    {
        $process = $this->runBin(['run', 'deploy:publish', '--pretend', '--release=20260101000000']);

        $this->assertStringContainsString(
            'echo "Publishing /deployment/path/releases/20260101000000"',
            $process->getOutput()
        );
        $this->assertMatchesRegularExpression(
            '/exolnet\/laravel-envoy \S+, laravel\/envoy \S+/',
            $process->getErrorOutput()
        );
    }

    public function testBinRunsTheSshCommand()
    {
        // tests/Mock/bin/ssh prints the command it was given instead of connecting.
        $process = $this->runBin(['ssh', '--env=production', '--ssh_user=root']);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertSame("ssh -A -o LogLevel=error root@hostname\n", $process->getOutput());
    }

    private function runBin(array $arguments): Process
    {
        $process = new Process(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/exolnet-envoy', ...$arguments],
            dirname($this->getEnvoyMockPath()),
            ['PATH' => dirname($this->getEnvoyMockPath()) . '/bin' . PATH_SEPARATOR . getenv('PATH')]
        );

        $process->run();

        return $process;
    }
}
