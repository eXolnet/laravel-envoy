<?php

namespace Exolnet\Envoy\Tests\Unit;

use Exolnet\Envoy\Console\Application;
use Exolnet\Envoy\Console\SshCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;

class SshCommandTest extends TestCase
{
    /**
     * @var string
     */
    private $cwd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cwd = getcwd();
        chdir(dirname($this->getEnvoyMockPath()));
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        parent::tearDown();
    }

    public static function provideArguments(): array
    {
        return [
            'default environment' => [
                ['--pretend'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
            'environment' => [
                ['--env=production', '--pretend'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
            'configuration overrides before --pretend' => [
                ['--env=production', '--ssh_user=root', '--ssh_host=example.com', '--pretend'],
                'ssh -A -o LogLevel=error root@example.com',
            ],
            'space-separated environment' => [
                ['--env', 'production', '--pretend'],
                'ssh -A -o LogLevel=error user@hostname',
            ],
        ];
    }

    public static function provideGlobalOptions(): array
    {
        return [
            'ansi'    => ['--ansi'],
            'no-ansi' => ['--no-ansi'],
            'quiet'   => ['--quiet'],
            'verbose' => ['--verbose'],
        ];
    }

    #[DataProvider('provideGlobalOptions')]
    public function testGlobalOptionsAreNotDeclaredAgain(string $option)
    {
        $application = new Application();
        $application->setAutoExit(false);

        // The command is replaced so it reads these arguments rather than PHPUnit's.
        $addCommand = method_exists($application, 'addCommand') ? 'addCommand' : 'add';
        $application->{$addCommand}(new SshCommand(['exolnet-envoy', 'ssh', $option, '--pretend']));

        $output = new BufferedOutput();
        $input = new ArrayInput(['command' => 'ssh', $option => true, '--pretend' => true]);
        $exitCode = $application->run($input, $output);

        $this->assertSame(0, $exitCode, $output->fetch());
    }

    #[DataProvider('provideArguments')]
    public function testPretendPrintsTheSshCommand(array $arguments, string $expected)
    {
        $command = new SshCommand(['exolnet-envoy', 'ssh', ...$arguments]);
        $tester = new CommandTester($command);

        $input = [];
        foreach ($arguments as $i => $argument) {
            if (! str_starts_with($argument, '--')) {
                continue;
            }

            $option = explode('=', $argument, 2);
            $next = $arguments[$i + 1] ?? null;
            $input[$option[0]] = $option[1] ?? ($next !== null && ! str_starts_with($next, '--') ? $next : true);
        }

        $this->assertSame(0, $tester->execute($input));
        $this->assertSame($expected, trim($tester->getDisplay()));
    }
}
