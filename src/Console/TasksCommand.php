<?php

namespace Exolnet\Envoy\Console;

use Laravel\Envoy\Compiler;
use Laravel\Envoy\Console\TasksCommand as BaseTasksCommand;
use Laravel\Envoy\TaskContainer;
use Symfony\Component\Console\Input\InputOption;

/**
 * Upstream's `tasks` command only reads `Envoy.blade.php` from the current directory.
 * This one also accepts `--path`, like `run`, and `--env` for projects without a default environment.
 */
class TasksCommand extends BaseTasksCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->addOption('path', null, InputOption::VALUE_REQUIRED, 'The path to the Envoy.blade.php file');
        $this->addOption('env', null, InputOption::VALUE_REQUIRED, 'The deployment environment');
    }

    /**
     * @return \Laravel\Envoy\TaskContainer
     */
    protected function loadTaskContainer()
    {
        $path = $this->option('path') ?: getcwd() . '/Envoy.blade.php';

        if (! file_exists($path)) {
            echo "{$path} not found.\n";

            exit(1);
        }

        $container = new TaskContainer();
        $container->load($path, new Compiler(), array_filter(['env' => $this->option('env')]));

        return $container;
    }
}
