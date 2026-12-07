<?php

namespace Chinkhuu\HubConnector\Tests\Feature;

use Chinkhuu\HubConnector\Tests\TestCase;

/**
 * An app that serves many hosts, such as one per tenant, binds the connector to a single host.
 */
class DomainTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('hub.domain', 'site.test');
        $app['config']->set('hub.secrets.action', [self::ACTION_SECRET]);
    }

    public function test_the_connector_answers_on_its_own_host(): void
    {
        $this->signedGet('https://site.test/_hub/v1/health', overrides: ['signed_path' => '/_hub/v1/health'])->assertOk();
    }

    public function test_the_connector_does_not_exist_on_any_other_host(): void
    {
        $this->get('https://tenant.example/_hub/v1/health')->assertNotFound();
        $this->get('https://tenant.example/_hub/v1/manifest')->assertNotFound();
        $this->get('https://tenant.example/_hub/v1/streams/invoices')->assertNotFound();
        $this->postJson('https://tenant.example/_hub/v1/actions/check_payment', ['id' => '1'])->assertNotFound();
    }

    public function test_a_request_without_credentials_on_its_own_host_is_still_rejected_not_hidden(): void
    {
        $this->get('https://site.test/_hub/v1/health')->assertUnauthorized();
    }
}
