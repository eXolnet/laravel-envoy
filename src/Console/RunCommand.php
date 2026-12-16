<?php

namespace Exolnet\Envoy\Console;

use Laravel\Envoy\Console\RunCommand as BaseRunCommand;

/**
 * Upstream's `run` command, with the SSH options hidden from the host prefix of each output line.
 */
class RunCommand extends BaseRunCommand
{
    /**
     * The host to display for a server, such as `user@host` for `-A -o LogLevel=error user@host`.
     *
     * The server ends with the host, after its SSH options. When the last word is an option,
     * the server is displayed as is.
     */
    public static function displayHost(string $server): string
    {
        $words = preg_split('/\s+/', trim($server));
        $host = end($words);

        if ($host === '' || $host === false || str_starts_with($host, '-')) {
            return $server;
        }

        return $host;
    }

    /**
     * @param string $host
     * @return string
     */
    protected function getHostColor($host)
    {
        return parent::getHostColor(static::displayHost($host));
    }
}
