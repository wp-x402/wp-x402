<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Api;

use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClassConstant;
use WpX402\WpX402\Api\Bots;
use WpX402\WpX402\Tests\TestCase;
use function add_filter;
use function array_keys;
use function count;
use function delete_transient;
use function remove_all_filters;

/**
 * Class BotsTest
 * @package WpX402\WpX402\Tests\Api
 */
#[CoversClass(Bots::class)]
class BotsTest extends TestCase
{

    private const array AGENTS = [
        'ClaudeBot' => ['operator' => 'Anthropic'],
        'GPTBot' => ['operator' => 'OpenAI'],
    ];
    private const string MY_BOT = 'MyBot';

    /**
     * Setup.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->deleteCache();
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        remove_all_filters(Bots::FILTER_AGENTS);
        $this->deleteCache();
        parent::tearDown();
    }

    /**
     * Test getAgents() returns the downloaded list.
     */
    public function testGetAgentsReturnsTheList(): void
    {
        $this->fakeHttp(self::AGENTS);

        $this->assertSame(self::AGENTS, Bots::getAgents());
    }

    /**
     * Test the filter can add and remove agents.
     */
    public function testFilterAddsAndRemovesAgents(): void
    {
        $this->fakeHttp(self::AGENTS);
        add_filter(Bots::FILTER_AGENTS, static function (array $agents): array {
            unset($agents['GPTBot']);
            $agents[self::MY_BOT] = [];

            return $agents;
        });

        $this->assertSame(['ClaudeBot', self::MY_BOT], array_keys(Bots::getAgents()));
    }

    /**
     * Test the filter runs after the cache, so the cached list isn't changed.
     */
    public function testFilterRunsAfterTheCache(): void
    {
        $this->fakeHttp(self::AGENTS);
        Bots::getAgents();
        add_filter(Bots::FILTER_AGENTS, static fn(array $agents): array => $agents + [self::MY_BOT => []]);

        $this->assertArrayHasKey(self::MY_BOT, Bots::getAgents());
        $this->assertSame(1, count($this->requests));
        remove_all_filters(Bots::FILTER_AGENTS);
        $this->assertSame(self::AGENTS, Bots::getAgents());
    }

    /**
     * Test a list that isn't JSON's object is empty, isn't cached, and can still be filtered.
     */
    public function testFailedDownloadIsEmptyAndNotCached(): void
    {
        $this->fakeHttp('not a list');

        $this->assertSame([], Bots::getAgents());
        add_filter(Bots::FILTER_AGENTS, static fn(array $agents): array => $agents + [self::MY_BOT => []]);
        $this->assertSame([self::MY_BOT => []], Bots::getAgents());
        $this->assertSame(2, count($this->requests));
    }

    /**
     * Test a filter that doesn't return an array gives an empty list.
     */
    public function testFilterThatIsNotAnArrayIsEmpty(): void
    {
        $this->fakeHttp(self::AGENTS);
        add_filter(Bots::FILTER_AGENTS, '__return_null');

        $this->assertSame([], Bots::getAgents());
    }

    /**
     * Delete the cached list, which outlives a test (this TestCase isn't WP_UnitTestCase).
     */
    private function deleteCache(): void
    {
        $prefix = new ReflectionClassConstant(Bots::class, 'PREFIX')->getValue();
        $url = $this->invoke(Bots::class, 'getRobotsUrl');
        delete_transient(Bots::getInstance()->getTransientKey($url, $prefix));
    }
}
