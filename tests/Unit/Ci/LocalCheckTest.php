<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

class LocalCheckTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    public function test_failed_command_preserves_exit_code_without_a_signal(): void
    {
        require_once self::ROOT.'/bin/ci/local-check';
        $process = new Process([PHP_BINARY, '-r', 'exit(7);']);
        $process->run();

        $failure = \Kojaya\LocalChecks\CheckProcessFailed::fromProcess($process, 'failed');

        $this->assertSame(7, $failure->exitCode);
        $this->assertNull($failure->signal);
    }

    public function test_effective_database_guard_rejects_a_shared_database_name(): void
    {
        $process = new Process([PHP_BINARY, 'bin/ci/local-check', 'verify-database', 'sqlite', ':memory:'], self::ROOT, [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'kojaya_erp',
            'DB_URL' => 'null',
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/kojaya-absent-'.bin2hex(random_bytes(8)).'.php',
        ]);

        $this->assertNotSame(0, $process->run());
        $this->assertStringContainsString('Effective database does not match', $process->getErrorOutput());
    }

    public function test_aggregate_rejects_a_missing_shard_artifact(): void
    {
        $directory = sys_get_temp_dir().'/kojaya-empty-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($directory, 0700));
        try {
            $process = new Process([PHP_BINARY, 'bin/ci/phpunit-aggregate', '--total=1', '--artifacts-dir='.$directory], self::ROOT);

            $this->assertNotSame(0, $process->run());
            $this->assertStringContainsString('Missing or empty coverage artifact', $process->getErrorOutput());
        } finally {
            rmdir($directory);
        }
    }

    public function test_junit_must_match_the_complete_inventory(): void
    {
        require_once self::ROOT.'/bin/ci/local-check';
        $report = tempnam(sys_get_temp_dir(), 'kojaya-result-');
        $inventory = tempnam(sys_get_temp_dir(), 'kojaya-inventory-');
        try {
            file_put_contents($report, '<testsuite><testcase class="Sample" name="test_one with data set #0" assertions="1"/><testcase class="Sample" name="test_one with data set &quot;admin#1@example&quot;" assertions="2"/></testsuite>');
            file_put_contents($inventory, '<testSuite xmlns="https://xml.phpunit.de/testSuite"><tests><testClass><testMethod id="Sample::test_one#admin#1@example"/><testMethod id="Sample::test_one#0"/></testClass></tests></testSuite>');
            $this->assertSame(['tests' => 2, 'assertions' => 3], \Kojaya\LocalChecks\checkJunit($report, $inventory));

            file_put_contents($report, '<testsuites><testsuite><testcase class="Sample" name="test_one" assertions="1"/></testsuite></testsuites>');
            file_put_contents($inventory, '<testSuite xmlns="https://xml.phpunit.de/testSuite"><tests><testClass><testMethod id="Sample::test_one"/><testMethod id="Sample::test_two"/></testClass></tests></testSuite>');

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Inventory mismatch');
            \Kojaya\LocalChecks\checkJunit($report, $inventory);
        } finally {
            unlink($report);
            unlink($inventory);
        }
    }

    public function test_candidate_checkout_preserves_staged_unstaged_binary_and_new_files(): void
    {
        require_once self::ROOT.'/bin/ci/local-check';
        $directory = sys_get_temp_dir().'/kojaya-checkout-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $source = $directory.'/source';
        mkdir($source, 0700);
        try {
            (new Process(['git', 'init', '--quiet', $source]))->mustRun();
            (new Process(['git', 'config', 'core.autocrlf', 'false'], $source))->mustRun();
            file_put_contents($source.'/tracked.txt', "original\n");
            file_put_contents($source.'/binary.bin', "\0original\xff");
            (new Process(['git', 'add', '.'], $source))->mustRun();
            (new Process(['git', '-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.test',
                '-c', 'commit.gpgsign=false', 'commit', '--quiet', '-m', 'fixture'], $source))->mustRun();
            file_put_contents($source.'/tracked.txt', "staged\n");
            (new Process(['git', 'add', 'tracked.txt'], $source))->mustRun();
            file_put_contents($source.'/tracked.txt', "working copy\n");
            file_put_contents($source.'/binary.bin', "\0modified\xfe");
            file_put_contents($source.'/new.txt', "new file\n");
            file_put_contents($source.'/.git/info/exclude', "secret.env\n");
            file_put_contents($source.'/secret.env', 'synthetic-private-value');
            $before = \Kojaya\LocalChecks\sourceIdentity($source);
            $result = \Kojaya\LocalChecks\materializeCandidate($directory.'/copy', $source);

            $this->assertSame($before, $result['source']);
            $this->assertSame($before, \Kojaya\LocalChecks\sourceIdentity($source));
            $this->assertSame("working copy\n", file_get_contents($directory.'/copy/tracked.txt'));
            $this->assertSame("\0modified\xfe", file_get_contents($directory.'/copy/binary.bin'));
            $this->assertSame("new file\n", file_get_contents($directory.'/copy/new.txt'));
            $this->assertFileDoesNotExist($directory.'/copy/secret.env');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Choose a new checkout directory');
            \Kojaya\LocalChecks\materializeCandidate($directory.'/copy', $source);
        } finally {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                if ($file->isDir()) {
                    rmdir($file->getPathname());
                } else {
                    chmod($file->getPathname(), 0600);
                    unlink($file->getPathname());
                }
            }
            rmdir($directory);
        }
    }
}
