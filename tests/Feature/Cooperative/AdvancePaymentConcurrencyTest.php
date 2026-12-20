<?php

namespace Tests\Feature\Cooperative;

use App\Models\CooperativeAdvancePayment;
use App\Models\CooperativePayment;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;

class AdvancePaymentConcurrencyTest extends AdvancePaymentTest
{
    // External PHP processes need committed fixtures. Reset only through the
    // framework testing trait, never through the historical down migrations.
    use DatabaseTruncation;

    public function refreshDatabase(): void {}

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql' || getenv('DB_DATABASE') !== 'kojaya_test') {
            throw new \RuntimeException('Use the isolated PostgreSQL test profile.');
        }
        parent::setUp();
    }

    public static function requestModes(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('requestModes')]
    public function test_two_processes_do_not_post_the_same_invoices_twice(bool $reuseKey): void
    {
        $data = $this->payload();
        $directory = sys_get_temp_dir().'/advance-concurrency-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $runner = <<<'PHP'
<?php
require $argv[1].'/vendor/autoload.php';
$app=require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$identity=Illuminate\Support\Facades\DB::selectOne("select current_database() as db, current_setting('data_directory') as dir");
if($identity->db!=='kojaya_test'||$identity->dir!==getenv('EXPECTED_TEST_PG_DIR'))exit(8);
config(['queue.default'=>'sync','services.fcm.enabled'=>false]);
Illuminate\Support\Facades\Queue::fake();
$user=App\Models\User::findOrFail($argv[3]);
$payload=json_decode(file_get_contents($argv[2].'/payload-'.$argv[4].'.json'),true,512,JSON_THROW_ON_ERROR);
file_put_contents($argv[2].'/ready-'.$argv[4],'ready');
$deadline=microtime(true)+15;
while(!file_exists($argv[2].'/go')){if(microtime(true)>$deadline)exit(9);usleep(10000);}
try {
 $group=app(App\Services\Cooperative\AdvancePaymentService::class)->store($payload,$user);
 file_put_contents($argv[2].'/result-'.$argv[4],(string)$group->id);
} catch (Illuminate\Validation\ValidationException $exception) {
 file_put_contents($argv[2].'/result-'.$argv[4],'REJECTED');
}
PHP;
        file_put_contents($directory.'/runner.php', $runner);
        file_put_contents($directory.'/payload-1.json', json_encode($data, JSON_THROW_ON_ERROR));
        file_put_contents($directory.'/payload-2.json', json_encode($reuseKey ? $data : [...$data, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()], JSON_THROW_ON_ERROR));
        $connection = config('database.connections.pgsql');
        $env = array_merge($_ENV, ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'kojaya_test', 'DB_URL' => '',
            'DB_HOST' => (string) $connection['host'], 'DB_PORT' => (string) $connection['port'], 'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'], 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            'EXPECTED_TEST_PG_DIR' => DB::selectOne("select current_setting('data_directory') as dir")->dir]);
        $processes = [];
        try {
            foreach ([1, 2] as $index) {
                $process = new Process([PHP_BINARY, $directory.'/runner.php', base_path(), $directory, (string) $this->operator->id, (string) $index], base_path(), $env);
                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 20;
            while ((! file_exists($directory.'/ready-1') || ! file_exists($directory.'/ready-2')) && microtime(true) < $deadline) {
                usleep(10000);
            }
            $this->assertFileExists($directory.'/ready-1');
            $this->assertFileExists($directory.'/ready-2');
            file_put_contents($directory.'/go', 'go');
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            }
            $results = [file_get_contents($directory.'/result-1'), file_get_contents($directory.'/result-2')];
            if ($reuseKey) {
                $this->assertSame($results[0], $results[1]);
                $this->assertNotSame('REJECTED', $results[0]);
            } else {
                $this->assertSame(1, count(array_filter($results, fn ($result) => $result === 'REJECTED')));
            }
            $this->assertSame(1, CooperativeAdvancePayment::count());
            $this->assertSame(6, CooperativePayment::count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            File::deleteDirectory($directory);
        }
    }
}
