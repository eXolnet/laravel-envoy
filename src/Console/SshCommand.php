<?php

namespace Exolnet\Envoy\Console;

use Laravel\Envoy\Compiler;
use Laravel\Envoy\Console\RunCommand as BaseRunCommand;
use Laravel\Envoy\Console\SshCommand as BaseSshCommand;
use Laravel\Envoy\TaskContainer;

/**
 * Upstream's `ssh` command, with the server built by this template from the command line options, like `run`.
 * Upstream only compiles the project's `@servers`, without options, `@import` or `@setup` (see fork commit 040d2d58).
 */
class SshCommand extends BaseSshCommand
{
    protected function configure(): void
    {
        parent::configure();

        // Accept `--env=…` and configuration overrides such as `--ssh_user=…`, as `run` does.
        $this->ignoreValidationErrors();
    }

    protected function loadTaskContainer()
    {
        $options = (new class () extends BaseRunCommand {
            public function options(): array
            {
                return $this->getOptions();
            }
        })->options();

        with($container = new TaskContainer())->load(Application::envoyPath(), new Compiler(), $options);

        return $container;
    }
}
