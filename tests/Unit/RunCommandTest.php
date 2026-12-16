<?php

namespace Exolnet\Envoy\Tests\Unit;

use Exolnet\Envoy\Console\RunCommand;
use PHPUnit\Framework\Attributes\DataProvider;

class RunCommandTest extends TestCase
{
    public static function provideServers(): array
    {
        return [
            'default options'      => ['-A -o LogLevel=error user@host.example.com', 'user@host.example.com'],
            'options with values'  => ['-A -o LogLevel=error -p 2222 -i ~/.ssh/key user@host', 'user@host'],
            'user and host'        => ['user@host.example.com', 'user@host.example.com'],
            'localhost'            => ['localhost', 'localhost'],
            'host without options' => ['host.example.com', 'host.example.com'],
            'host alias'           => ['-A -o LogLevel=error preprod', 'preprod'],
            'option last'          => ['user@host -v', 'user@host -v'],
            'empty'                => ['', ''],
        ];
    }

    #[DataProvider('provideServers')]
    public function testDisplayHostHidesTheSshOptions(string $server, string $expected)
    {
        $this->assertSame($expected, RunCommand::displayHost($server));
    }
}
