<?php

namespace Exolnet\Envoy\Console;

use Composer\InstalledVersions;
use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\ExceptionInterface;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Application extends BaseApplication
{
    public function __construct()
    {
        parent::__construct('Exolnet Envoy', static::version('exolnet/laravel-envoy'));

        $addCommand = method_exists($this, 'addCommand') ? 'addCommand' : 'add';

        $this->{$addCommand}(new RunCommand());
        $this->{$addCommand}(new TasksCommand());
        $this->{$addCommand}(new SshCommand());
    }

    /**
     * The Envoy file of this package, used as the entry point.
     */
    public static function envoyPath(): string
    {
        return dirname(__DIR__, 2) . '/Envoy.blade.php';
    }

    /**
     * Add `--path` to the arguments when the command accepts it and none is given.
     *
     * @param array<int, string> $argv
     * @return array<int, string>
     */
    public function withDefaultPath(array $argv, ?string $path = null): array
    {
        foreach ($argv as $argument) {
            if ($argument === '--path' || str_starts_with($argument, '--path=')) {
                return $argv;
            }
        }

        try {
            $name = (new ArgvInput($argv))->getFirstArgument();
            $command = $name ? $this->find($name) : null;
        } catch (ExceptionInterface) {
            return $argv;
        }

        if (! $command || ! $command->getDefinition()->hasOption('path')) {
            return $argv;
        }

        $argv[] = '--path=' . ($path ?? static::envoyPath());

        return $argv;
    }

    protected function doRunCommand(Command $command, InputInterface $input, OutputInterface $output): int
    {
        if ($command instanceof RunCommand) {
            $errorOutput = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

            $errorOutput->writeln(sprintf(
                '<comment>exolnet/laravel-envoy %s, laravel/envoy %s</comment>',
                static::version('exolnet/laravel-envoy'),
                static::version('laravel/envoy')
            ));
        }

        return parent::doRunCommand($command, $input, $output);
    }

    protected static function version(string $package): string
    {
        if (! InstalledVersions::isInstalled($package)) {
            return 'unknown';
        }

        return InstalledVersions::getPrettyVersion($package) ?? 'unknown';
    }
}
