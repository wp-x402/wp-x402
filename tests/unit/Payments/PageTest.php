<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Symfony\Component\HttpFoundation\Request;
use WPDieException;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Payments\Export;
use WpX402\WpX402\Payments\Page;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Payments\Report;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\Payments\Widget;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Telemetry\EventType;
use WpX402\WpX402\Tests\TestCase;
use function explode;
use function fopen;
use function ob_get_clean;
use function ob_start;
use function rewind;
use function stream_get_contents;
use function trim;
use function wp_create_nonce;
use function wp_delete_post;
use function wp_insert_post;
use function wp_set_current_user;
use function wp_styles;

/**
 * Tests for the screens that read the payments log.
 * @package WpX402\WpX402\Tests\Payments
 */
#[CoversClass(Export::class)]
#[CoversClass(Page::class)]
#[CoversClass(Report::class)]
#[CoversClass(Widget::class)]
#[UsesClass(Payment::class)]
#[UsesClass(Repository::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ServiceProvider::class)]
#[UsesClass(Setting::class)]
class PageTest extends TestCase
{

    private const int DELETED_POST = 999999;

    private int $post;
    private Repository $payments;

    /**
     * Two payments on Testnet and one on Mainnet, for a post and for one that's gone.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->payments = $this->getPayments();
        $this->post = (int)wp_insert_post(['post_title' => '=Tips & "tricks"', 'post_status' => 'publish']);
        $now = new DateTimeImmutable();
        $this->payments->add(
            new Payment($this->post, 10000, Testnet::BASE->value, '0xold', '0x01', $now->modify('-20 days'))
        );
        $this->payments->add(new Payment(self::DELETED_POST, 1234500, Testnet::BASE->value, '', '0x02', $now));
        $this->payments->add(new Payment($this->post, 5000000, Mainnet::BASE->value, '0xmain', '0x03', $now));
        $this->payments->count(EventType::REQUIRED);
        $this->payments->count(EventType::REQUIRED);
        $this->payments->count(EventType::SUCCESS);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        wp_delete_post($this->post, true);
        wp_set_current_user(0);
        $this->setStaticRequest(Page::class, null);
        $this->setStaticRequest(Export::class, null);
        unset($_REQUEST['_wpnonce']);
        parent::tearDown();
    }

    /**
     * Test the report's totals, posts and events.
     */
    public function testReport(): void
    {
        $report = new Report($this->payments, Api::NETWORK_TESTNET);
        $this->assertSame(['count' => 1, 'amount' => 1234500], $report->getTotals(Report::WEEK));
        $this->assertSame(['count' => 2, 'amount' => 1244500], $report->getTotals());
        $this->assertSame(self::DELETED_POST, $report->getTopPosts()[0]['post_id']);
        $this->assertSame('0x01', $report->getPayments(1, 2)[0]->transaction);
        $this->assertSame(
            ['payment_required' => 2, 'payment_success' => 1, 'payment_failed' => 0],
            $report->getEvents()
        );
        $this->assertSame(
            ['count' => 1, 'amount' => 5000000],
            (new Report($this->payments, Api::NETWORK_MAINNET))->getTotals()
        );
    }

    /**
     * Test the page shows the network in the settings, or the one asked for.
     */
    public function testRender(): void
    {
        $html = $this->renderPage([]);
        $this->assertStringContainsString('1.2445 USDC', $html);
        $this->assertStringContainsString('https://sepolia.basescan.org/tx/0x02', $html);
        $this->assertStringContainsString('Post 999999', $html);
        $this->assertStringNotContainsString('0xmain', $html);
        $latest = (new Report($this->payments, Api::NETWORK_TESTNET))->getPayments(1)[0]->id;
        $this->assertStringContainsString("data-latest=\"$latest\"", $html);
        $this->assertStringContainsString('data-wp-x402-live="payments"', $html);
        $this->assertStringNotContainsString(
            'data-wp-x402-live="payments"',
            $this->renderPage([Page::ARG_PAGE => '2']),
            'Older payments stay put.'
        );

        $html = $this->renderPage([Page::ARG_NETWORK => Api::NETWORK_MAINNET, Page::ARG_PAGE => '0']);
        $this->assertStringContainsString('5.00 USDC', $html);
        $this->assertStringContainsString('0xmain', $html);
        $this->assertStringNotContainsString('0xold', $html);
    }

    /**
     * Test the page without payments, and without a container.
     */
    public function testRenderEmpty(): void
    {
        $this->getPayments();
        $html = $this->renderPage([]);
        $this->assertStringContainsString('No payments yet.', $html);
        $this->assertStringNotContainsString('<form', $html);

        ob_start();
        (new Page())->render();
        (new Widget())->render();
        $this->assertSame('', ob_get_clean());
    }

    /**
     * Test the styles are added on the page only.
     */
    public function testAddInlineStyles(): void
    {
        $this->invoke(new Page(), 'addInlineStyles', 'index.php');
        $this->assertNotContains(Page::STYLES, (array)wp_styles()->get_data(Page::STYLE_HANDLE, 'after'));
        $this->invoke(new Page(), 'addInlineStyles', 'tools_page_wp-x402-payments');
        $this->assertContains(Page::STYLES, (array)wp_styles()->get_data(Page::STYLE_HANDLE, 'after'));
    }

    /**
     * Test getUrl().
     */
    public function testGetUrl(): void
    {
        $this->assertStringEndsWith('/tools.php?page=wp-x402-payments', Page::getUrl());
        $this->assertStringEndsWith('&network=mainnet&paged=2', Page::getUrl(Api::NETWORK_MAINNET, 2));
    }

    /**
     * Test the dashboard box.
     */
    public function testWidget(): void
    {
        ob_start();
        (new Widget($this->getContainer()))->render();
        $html = (string)ob_get_clean();
        $this->assertStringContainsString('<strong>1.2345 USDC</strong> from 1 payment in the last 7 days', $html);
        $this->assertStringContainsString('<strong>1.2445 USDC</strong> from 2 payments in the last 30 days', $html);
    }

    /**
     * Test the CSV has every payment on the network, and nothing a spreadsheet would run.
     */
    public function testWrite(): void
    {
        $stream = fopen('php://memory', 'w+');
        (new Export())->write(new Report($this->payments, Api::NETWORK_TESTNET), $stream);
        rewind($stream);
        $rows = explode("\n", trim((string)stream_get_contents($stream)));

        $this->assertCount(3, $rows);
        $this->assertStringContainsString(',1.234500,"Post 999999",,eip155:84532,,0x02', $rows[1]);
        $this->assertStringContainsString(',0.010000,"\'=Tips & ', $rows[2]);
    }

    /**
     * Value, escaped.
     * @return array<string, array{string, string}>
     */
    public static function cellProvider(): array
    {
        return [
            'formula' => ['=1+1', "'=1+1"],
            'at' => ['@SUM(A1)', "'@SUM(A1)"],
            'tab' => ["\t=1", "'\t=1"],
            'text' => ['A post', 'A post'],
            'empty' => ['', ''],
        ];
    }

    /**
     * Test escapeCell().
     */
    #[DataProvider('cellProvider')]
    public function testEscapeCell(string $value, string $expected): void
    {
        $this->assertSame($expected, Export::escapeCell($value));
    }

    /**
     * Test only administrators can download the CSV.
     */
    public function testDownloadForbidden(): void
    {
        $_REQUEST['_wpnonce'] = wp_create_nonce(Export::ACTION);
        $this->expectException(WPDieException::class);
        $this->invoke(new Export($this->getContainer()), 'download');
    }

    /**
     * Render the page for a query.
     * @param array<string, string> $query
     * @return string
     */
    private function renderPage(array $query): string
    {
        $this->setStaticRequest(Page::class, new Request($query));
        ob_start();
        (new Page($this->getContainer()))->render();

        return (string)ob_get_clean();
    }
}
