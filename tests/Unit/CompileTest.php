<?php

namespace Exolnet\Envoy\Tests\Unit;

use Laravel\Envoy\Compiler;
use Laravel\Envoy\TaskContainer;
use PHPUnit\Framework\Attributes\DataProvider;

class CompileTest extends TestCase
{
    /**
     * @var string|null
     */
    private $projectPath;

    /**
     * @var string
     */
    private $cwd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cwd = getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);

        if ($this->projectPath && is_dir($this->projectPath)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->projectPath, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }

            rmdir($this->projectPath);
        }

        parent::tearDown();
    }

    public function testEnvoyConfigurationCanBeCompiled()
    {
        $content = file_get_contents($this->getEnvoyPath());

        $compiler = new Compiler();
        $result = $compiler->compile($content);
        $this->assertEquals(1, preg_match('/\$__container->startMacro\(\'deploy\'\);/s', $result, $matches));
    }

    public function testEnvoyConfigurationImportsTheProjectTasksLast()
    {
        $container = $this->loadFrom(dirname($this->getEnvoyMockPath()));

        $this->assertArrayHasKey('setup', $container->getMacros());
        $this->assertArrayHasKey('deploy', $container->getMacros());
        $this->assertArrayHasKey('deploy:check', $container->getTasks());

        // Tasks defined only by the project receive the template's variables.
        $this->assertSame('echo "Hello production"', $container->getTasks()['project:hello']);

        // Tasks defined again by the project replace the template's.
        $this->assertSame(
            'echo "Publishing /deployment/path/releases/20260101000000"',
            $container->getTasks()['deploy:publish']
        );
    }

    public function testEnvoyConfigurationLoadsWithoutAProjectFile()
    {
        $container = $this->loadFrom($this->makeProject(null));

        $this->assertArrayHasKey('deploy', $container->getMacros());
        $this->assertSame('true', $container->getTasks()['deploy:publish']);
        $this->assertArrayNotHasKey('project:hello', $container->getTasks());
    }

    public static function provideProjectImports(): array
    {
        return [
            'single quotes' => ["@import('exolnet/laravel-envoy')"],
            'double quotes' => ['@import("exolnet/laravel-envoy")'],
            'spaces'        => ["  @import ( 'exolnet/laravel-envoy' )  "],
            'vendor path'   => ["@import('vendor/exolnet/laravel-envoy/Envoy.blade.php')"],
            'absolute path' => ['@import("/home/user/.composer/vendor/exolnet/laravel-envoy/Envoy")'],
            'no import'     => [''],
        ];
    }

    #[DataProvider('provideProjectImports')]
    public function testEnvoyConfigurationStripsTheLegacyImport(string $import)
    {
        $project = $import . "\n\n@task('deploy:publish')\n    echo \"{{ \$currentPath }}\"\n@endtask\n";

        $container = $this->loadFrom($this->makeProject($project));

        $this->assertSame('echo "/deployment/path/current"', $container->getTasks()['deploy:publish']);
        $this->assertArrayHasKey('deploy:check', $container->getTasks());
    }

    #[DataProvider('provideProjectImports')]
    public function testProjectOverridesOfRunSubtasksAreUsed(string $import)
    {
        $project = $import . "\n\n@task('deploy:link:dirs')\n    echo custom\n@endtask\n";

        $container = $this->loadFrom($this->makeProject($project));

        $this->assertStringContainsString('echo custom', $container->getTasks()['deploy:link']);
    }

    public function testTemplateIsLoadedOnceWhenTheProjectImportsItByPath()
    {
        $project = "@import('" . $this->getEnvoyPath() . "')\n\n@task('deploy:publish')\n    echo project\n@endtask\n";

        $container = $this->loadFrom($this->makeProject($project));

        $this->assertSame('echo project', $container->getTasks()['deploy:publish']);
        $this->assertCount(1, $container->getFinishedCallbacks());
        $this->assertCount(1, $container->getErrorCallbacks());
    }

    public function testProjectErrorHandlersRunBeforeTheTemplateThrows()
    {
        $project = "@import('exolnet/laravel-envoy')\n\n@error\n    echo 'project:' . \$task;\n@enderror\n";

        $callbacks = $this->loadFrom($this->makeProject($project))->getErrorCallbacks();

        $this->assertCount(2, $callbacks);

        ob_start();
        try {
            foreach ($callbacks as $callback) {
                $callback('project:fail');
            }

            $this->fail('The template\'s error handler should throw.');
        } catch (\Exception $e) {
            $this->assertSame('Whoops, looks like something went wrong.', $e->getMessage());
        } finally {
            $output = ob_get_clean();
        }

        $this->assertSame('project:project:fail', $output);
    }

    public function testProjectImportsRelativeToItsDirectory()
    {
        $project = $this->makeProject("@import(\$__dir . '/deploy/tasks.blade.php')\n");

        mkdir($project . '/deploy');
        file_put_contents(
            $project . '/deploy/tasks.blade.php',
            "@task('project:included')\n    echo included\n@endtask\n"
        );

        $container = $this->loadFrom($project);

        $this->assertSame('echo included', $container->getTasks()['project:included']);

        // The temporary copy of the project's file is removed.
        $files = array_values(array_diff(scandir($project), ['.', '..']));
        $this->assertSame(['Envoy.blade.php', 'config', 'deploy'], $files);
    }

    public static function provideConfFiles(): array
    {
        return [
            'with extension' => ['Deploy.blade.php'],
            'without extension' => ['Deploy'],
        ];
    }

    #[DataProvider('provideConfFiles')]
    public function testConfSelectsTheProjectFile(string $conf)
    {
        $project = $this->makeProject("@task('project:hello')\n    echo envoy\n@endtask\n");
        file_put_contents(
            $project . '/Deploy.blade.php',
            "@import('exolnet/laravel-envoy')\n\n@task('project:hello')\n    echo deploy\n@endtask\n"
        );

        $container = $this->loadFrom($project, ['conf' => $conf]);

        $this->assertSame('echo deploy', $container->getTasks()['project:hello']);
    }

    public static function provideInvalidConfs(): array
    {
        return [
            'without a value' => [true],
            'missing file' => ['Deplo.blade.php'],
        ];
    }

    #[DataProvider('provideInvalidConfs')]
    public function testInvalidConfIsRefused(string|bool $conf)
    {
        $this->expectException(\InvalidArgumentException::class);
        $level = ob_get_level();

        try {
            $project = $this->makeProject("@task('project:hello')\n    echo envoy\n@endtask\n");
            $this->loadFrom($project, ['conf' => $conf]);
        } finally {
            // Upstream leaves its output buffer open when the file throws.
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }

    private function loadFrom(string $directory, array $data = []): TaskContainer
    {
        chdir($directory);

        $container = new TaskContainer();
        $container->load($this->getEnvoyPath(), new Compiler(), $data + ['release' => '20260101000000']);

        return $container;
    }

    private function makeProject(?string $envoy): string
    {
        $this->projectPath = sys_get_temp_dir() . '/exolnet-envoy-test-' . bin2hex(random_bytes(4));

        mkdir($this->projectPath . '/config', 0777, true);
        copy(dirname($this->getEnvoyMockPath()) . '/config/deploy.php', $this->projectPath . '/config/deploy.php');

        if ($envoy !== null) {
            file_put_contents($this->projectPath . '/Envoy.blade.php', $envoy);
        }

        return $this->projectPath;
    }
}
