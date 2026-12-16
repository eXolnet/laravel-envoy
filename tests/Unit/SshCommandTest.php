<?php

namespace Exolnet\Envoy\Tests\Unit;

use Exolnet\Envoy\Console\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\BufferedOutput;

class SshCommandTest extends TestCase
{
    /**
     * @var string
     */
    private $cwd;

    /**
     * @var array<int, string>
     */
    private $argv;

    /**
     * @var string
     */
    private $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cwd = getcwd();
        $this->argv = $_SERVER['argv'];
        $this->path = getenv('PATH');

        chdir(dirname($this->getEnvoyMockPath()));

        // tests/Mock/bin/ssh prints the command it was given instead of connecting.
        putenv('PATH=' . dirname($this->getEnvoyMockPath()) . '/bin' . PATH_SEPARATOR . $this->path);
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->path);
        $_SERVER['argv'] = $this->argv;
        chdir($this->cwd);

        parent::tearDown();
    }

    public static function provideArguments(): array
    {
        return [
            'default environment' => [
                [],
                'ssh -A -o LogLevel=error user@hostname',
            ],
            'environment' => [
                ['--env=production'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
            'configuration overrides after --env' => [
                ['--env=production', '--ssh_user=root', '--ssh_host=example.com'],
                'ssh -A -o LogLevel=error root@example.com',
            ],
            'configuration overrides before --env' => [
                ['--ssh_user=root', '--env=production'],
                'ssh -A -o LogLevel=error root@hostname',
            ],
            'global options before --env' => [
                ['-v', '--ansi', '--env=production'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
            'global options after --env' => [
                ['--env=production', '--no-ansi', '-v'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
        ];
    }

    #[DataProvider('provideArguments')]
    public function testSshRunsTheEnvironmentServer(array $arguments, string $expected)
    {
        [$exitCode, $ssh] = $this->runSsh($arguments);

        $this->assertSame(0, $exitCode);
        $this->assertSame($expected, trim($ssh));
    }

    public function testQuietStillConnects()
    {
        [$exitCode, $ssh] = $this->runSsh(['--env=production', '--quiet']);

        $this->assertSame(0, $exitCode);
        $this->assertSame('ssh -A -o LogLevel=error user@hostname', trim($ssh));
    }

    /**
     * Run `exolnet-envoy ssh` with these arguments, and return its exit code and what the fake ssh printed.
     *
     * @param array<int, string> $arguments
     * @return array{int, string}
     */
    private function runSsh(array $arguments): array
    {
        // Upstream's run command reads the options from $_SERVER['argv'].
        $_SERVER['argv'] = ['exolnet-envoy', 'ssh', ...$arguments];

        $application = new Application();
        $application->setAutoExit(false);

        ob_start();
        $exitCode = $application->run(new ArgvInput($_SERVER['argv']), new BufferedOutput());

        return [$exitCode, ob_get_clean()];
    }
}
