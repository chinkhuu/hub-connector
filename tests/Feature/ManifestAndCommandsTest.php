<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\Fixtures\TestAdapter;
use Chinkhuu\HubConnector\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class ManifestAndCommandsTest extends TestCase
{
    public function test_manifest_describes_the_site_and_its_streams(): void
    {
        $this->signedGet('/_hub/v1/manifest')
            ->assertOk()
            ->assertExactJson([
                'connector' => ['version' => '0.3.0', 'protocol' => 1],
                'site' => [
                    'key' => 'test-site',
                    'name' => 'Test Site',
                    'url' => 'https://site.test',
                    'timezone' => 'Asia/Ulaanbaatar',
                    'currency' => 'MNT',
                ],
                'security' => ['ip_restricted' => false, 'actions_enabled' => false],
                'streams' => [
                    ['name' => 'invoices', 'kind' => 'revenue', 'description' => 'Paid invoices'],
                    ['name' => 'expenses', 'kind' => 'expense', 'description' => null],
                ],
                'actions' => [],
            ]);
    }

    public function test_manifest_reports_when_calls_are_restricted_by_address(): void
    {
        config(['hub.allowed_ips' => ['127.0.0.1']]);

        $this->signedGet('/_hub/v1/manifest')
            ->assertOk()
            ->assertJsonPath('security.ip_restricted', true);
    }

    public function test_secret_command_prints_a_secret_long_enough_to_enable_the_connector(): void
    {
        Artisan::call('hub:secret');

        $this->assertMatchesRegularExpression('/^HUB_READ_SECRET=[a-f0-9]{64}$/m', Artisan::output());
    }

    public function test_check_command_reports_stream_totals_when_ready(): void
    {
        $this->paidInvoice(['amount' => '9900.00']);
        $this->paidInvoice(['amount' => '14900.00']);
        $this->paidInvoice(['amount' => '9900.00', 'status' => 'PENDING', 'paid_at' => null]);
        $this->expense(['amount' => '50000.00']);

        $exitCode = Artisan::call('hub:check');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString(TestAdapter::class, $output);
        $this->assertMatchesRegularExpression('/invoices\s*\|\s*revenue\s*\|\s*2\s*\|\s*24,800/', $output);
        $this->assertMatchesRegularExpression('/expenses\s*\|\s*expense\s*\|\s*1\s*\|\s*50,000/', $output);
    }

    public function test_check_command_fails_and_names_what_is_missing(): void
    {
        config(['hub.secrets.read' => ['too-short'], 'hub.adapter' => null]);

        $exitCode = Artisan::call('hub:check');
        $output = Artisan::output();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('HUB_READ_SECRET', $output);
        $this->assertStringContainsString('adapter', $output);
    }
}
