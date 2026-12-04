<?php

namespace LinnoSDK\Telemetry\Tests\Drivers;

use LinnoSDK\Telemetry\Drivers\PostHogDriver;
use LinnoSDK\Telemetry\Helpers\Utils;
use Mockery;
use PostHog\PostHog;
use PHPUnit\Framework\TestCase;

class PostHogDriverTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendReturnsTrueOnSuccess()
    {
        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()
            ->shouldReceive('capture')->once()
            ->shouldReceive('flush')->once();

        $this->assertTrue($driver->send('event', []));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendReturnsFalseOnFailure()
    {
        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()->andThrow(new \Exception('error'));

        $this->assertFalse($driver->send('event', []));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testGetLastErrorReturnsErrorMessage()
    {
        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()->andThrow(new \Exception('error message'));

        $driver->send('event', []);

        $this->assertEquals('error message', $driver->getLastError());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendWithMalformedHostUrl()
    {
        $driver = new PostHogDriver('malformed-url');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()->andThrow(new \Exception('cURL error'));

        $this->assertFalse($driver->send('event', []));
        $this->assertStringContainsString('cURL error', $driver->getLastError());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendWithLargePayload()
    {
        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()
            ->shouldReceive('capture')->once()
            ->shouldReceive('flush')->once();

        $largePayload = array_fill(0, 1000, 'a');
        $this->assertTrue($driver->send('event', ['large_payload' => $largePayload]));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendWithNonJsonErrorResponse()
    {
        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        Mockery::mock('alias:' . PostHog::class)
            ->shouldReceive('init')->once()->andThrow(new \Exception('not a json response'));

        $this->assertFalse($driver->send('event', []));
        $this->assertEquals('not a json response', $driver->getLastError());
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendUsesUniqueIdAsDistinctIdAndNeverAliases()
    {
        wp_reset_stubs();
        $expectedUuid = '11111111-2222-4333-8444-555555555555';
        $capturedPayload = null;

        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        $mock = Mockery::mock('alias:' . PostHog::class);
        $mock->shouldReceive('init')->once();
        $mock->shouldReceive('capture')->once()->with(Mockery::on(function (array $payload) use (&$capturedPayload) {
            $capturedPayload = $payload;
            return true;
        }));
        $mock->shouldReceive('flush')->once();
        $mock->shouldNotReceive('alias');

        $this->assertTrue($driver->send('activation/plugin_activated', [
            'unique_id' => $expectedUuid,
            'site_url'  => 'http://localhost',
        ]));

        $this->assertSame($expectedUuid, $capturedPayload['distinctId']);
        $this->assertNotSame(md5(home_url()), $capturedPayload['distinctId']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSendFallsBackToPersistedSiteProfileIdWhenUniqueIdOmitted()
    {
        wp_reset_stubs();
        $capturedPayload = null;

        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        $mock = Mockery::mock('alias:' . PostHog::class);
        $mock->shouldReceive('init')->once();
        $mock->shouldReceive('capture')->once()->with(Mockery::on(function (array $payload) use (&$capturedPayload) {
            $capturedPayload = $payload;
            return true;
        }));
        $mock->shouldReceive('flush')->once();
        $mock->shouldNotReceive('alias');

        $this->assertTrue($driver->send('custom_event', []));

        $expectedProfileId = Utils::getSiteProfileId();
        $this->assertSame($expectedProfileId, $capturedPayload['distinctId']);
        $this->assertNotSame(md5(home_url()), $capturedPayload['distinctId']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSeparateInstallsWithSameHomeUrlProduceDistinctIds()
    {
        $captured = [];

        $driver = new PostHogDriver('host');
        $driver->setApiKey('key');

        $mock = Mockery::mock('alias:' . PostHog::class);
        $mock->shouldReceive('init')->twice();
        $mock->shouldReceive('capture')->twice()->with(Mockery::on(function (array $payload) use (&$captured) {
            $captured[] = $payload['distinctId'];
            return true;
        }));
        $mock->shouldReceive('flush')->twice();
        $mock->shouldNotReceive('alias');

        // First install
        wp_reset_stubs();
        $firstSiteId = Utils::getUniqueSiteId();
        $this->assertSame($firstSiteId, Utils::getUniqueSiteId());
        $this->assertNotSame(md5(home_url()), $firstSiteId);
        $driver->send('activation/plugin_activated', ['unique_id' => $firstSiteId]);

        // Second fresh install with the exact same home_url()
        wp_reset_stubs();
        $secondSiteId = Utils::getUniqueSiteId();
        $this->assertNotSame(md5(home_url()), $secondSiteId);
        $driver->send('activation/plugin_activated', ['unique_id' => $secondSiteId]);

        $this->assertCount(2, $captured);
        $this->assertSame($firstSiteId, $captured[0]);
        $this->assertSame($secondSiteId, $captured[1]);
        $this->assertNotSame($captured[0], $captured[1]);
    }
}
