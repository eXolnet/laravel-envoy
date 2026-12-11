<?php

namespace Exolnet\Envoy\Console;

use Exolnet\Envoy\ConfigDeploy;
use Illuminate\Support\Str;
use Laravel\Envoy\ConfigurationParser;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Connect to the server of an environment from the project's `config/deploy.php`.
 *
 * Upstream's `ssh` command only reads `@servers` from the project's Envoy file, without
 * running `@setup`, so it can't build the server of this template. This one runs the same
 * `ssh` command as the `exolnet/envoy` fork did.
 */
class SshCommand extends Command
{
    use ConfigurationParser;

    /**
     * @var array<int, string>
     */
    protected $argv;

    /**
     * Symfony's global options, which must not be declared again or passed to the configuration.
     *
     * @var array<int, string>
     */
    protected $globalOptions = [
        'help',
        'quiet',
        'silent',
        'verbose',
        'version',
        'ansi',
        'no-ansi',
        'no-interaction',
    ];

    /**
     * @param array<int, string>|null $argv
     */
    public function __construct(?array $argv = null)
    {
        $this->argv = $argv ?? $_SERVER['argv'] ?? [];

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('ssh')
            ->setDescription('Connect to the server of an environment.')
            ->addOption('env', null, InputOption::VALUE_REQUIRED, 'The deployment environment')
            ->addOption('pretend', null, InputOption::VALUE_NONE, 'Print the ssh command instead of running it');

        // Other options, such as --ssh_user or --configFile, override the configuration like they do for `run`.
        foreach ($this->argv as $argument) {
            if (! Str::startsWith($argument, '--')) {
                continue;
            }

            $option = explode('=', substr($argument, 2), 2);

            if (
                $option[0] !== ''
                && ! in_array($option[0], $this->globalOptions, true)
                && ! $this->getDefinition()->hasOption($option[0])
            ) {
                $this->addOption(
                    $option[0],
                    null,
                    count($option) === 1 ? InputOption::VALUE_NONE : InputOption::VALUE_REQUIRED
                );
            }
        }
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $options = $this->getOptions();

        if ($input->getOption('env')) {
            $options['env'] = $input->getOption('env');
        }

        $environment = (new ConfigDeploy($options))->getEnvironment();

        $server = $environment->buildServerString();
        $command = 'ssh ' . ($this->getConfiguredServer($server) ?: $server);

        if ($input->getOption('pretend')) {
            $output->writeln($command, OutputInterface::OUTPUT_RAW);

            return 0;
        }

        passthru($command, $exitCode);

        return $exitCode;
    }

    /**
     * The command line options, as `run` passes them to the template.
     *
     * @return array<string, string|bool>
     */
    protected function getOptions(): array
    {
        $options = [];

        foreach ($this->argv as $argument) {
            if (! Str::startsWith($argument, '--')) {
                continue;
            }

            $option = explode('=', substr($argument, 2), 2);

            if (in_array($option[0], $this->globalOptions, true)) {
                continue;
            }

            $value = $option[1] ?? true;

            $options[Str::camel($option[0])] = $value;
            $options[Str::snake($option[0])] = $value;
        }

        return $options;
    }
}
