<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests;

use PHPUnit\Framework\Attributes\CoversFunction;
use WpX402\WpX402\Middleware\Middleware;
use function WpX402\WpX402\anonymizer;
use function WpX402\WpX402\middleware;

/**
 * Class FunctionsTest
 * @package WpX402\WpX402\Tests
 */
#[CoversFunction('WpX402\WpX402\middleware')]
#[CoversFunction('WpX402\WpX402\anonymizer')]
class FunctionsTest extends TestCase
{

    /**
     * Test middleware() returns a shared instance.
     */
    public function testMiddleware(): void
    {
        $this->assertInstanceOf(Middleware::class, middleware());
        $this->assertSame(middleware(), middleware());
    }

    /**
     * Test anonymizer() returns a shared instance, with an ID that stays the same.
     */
    public function testAnonymizer(): void
    {
        $this->assertSame(anonymizer(), anonymizer());
        $this->assertNotEmpty(anonymizer()->uuid());
        $this->assertSame(anonymizer()->uuid(), anonymizer()->uuid());
    }
}
