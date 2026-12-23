<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\Payments;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\Api\Api;
use WpX402\WpX402\Networks\Mainnet;
use WpX402\WpX402\Networks\Testnet;
use WpX402\WpX402\Payments\Live;
use WpX402\WpX402\Payments\Page;
use WpX402\WpX402\Payments\Payment;
use WpX402\WpX402\Payments\Report;
use WpX402\WpX402\Payments\Repository;
use WpX402\WpX402\Payments\Schema;
use WpX402\WpX402\ServiceProvider;
use WpX402\WpX402\Tests\TestCase;
use function implode;
use function wp_delete_user;
use function wp_dequeue_script;
use function wp_insert_user;
use function wp_script_is;
use function wp_scripts;
use function wp_set_current_user;
use const ABSPATH;

/**
 * Class LiveTest
 * @package WpX402\WpX402\Tests\Payments
 */
#[CoversClass(Live::class)]
#[UsesClass(Page::class)]
#[UsesClass(Payment::class)]
#[UsesClass(Report::class)]
#[UsesClass(Repository::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ServiceProvider::class)]
class LiveTest extends TestCase
{

    /**
     * What other plugins added to the heartbeat's answer.
     */
    private const array RESPONSE = ['other' => 'answer'];

    private int $administrator;
    private Live $live;
    private Repository $payments;

    /**
     * An administrator, and an empty payments log.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->payments = $this->getPayments();
        $this->live = new Live($this->getContainer());
        $this->administrator = (int)wp_insert_user([
            'role' => 'administrator',
            'user_login' => 'live-administrator',
            'user_pass' => __FUNCTION__,
        ]);
        wp_set_current_user($this->administrator);
    }

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        wp_set_current_user(0);
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($this->administrator);
        wp_dequeue_script(Live::HANDLE);
        parent::tearDown();
    }

    /**
     * Test the first payment on a network, the ones after it, and nothing new.
     */
    public function testHeartbeatReceived(): void
    {
        $this->assertSame(self::RESPONSE, $this->beat(0));

        $this->pay(10000, Testnet::BASE);
        $first = $this->beat(0);
        $this->assertSame('answer', $first['other']);
        $this->assertSame(
            'Your first Testnet payment came in: 0.01 USDC',
            $first[Live::HANDLE][Live::KEY_MESSAGE]
        );
        $latest = $first[Live::HANDLE][Live::KEY_LATEST];
        $this->assertSame(self::RESPONSE, $this->beat($latest));

        $this->pay(5000000, Mainnet::BASE);
        $this->assertSame(self::RESPONSE, $this->beat($latest), 'Another network is not news here.');

        $this->pay(10000, Testnet::BASE);
        $this->assertStringStartsWith('1 new payment at ', $this->beat($latest)[Live::HANDLE][Live::KEY_MESSAGE]);

        $this->pay(1230000, Testnet::BASE);
        $news = $this->beat($latest)[Live::HANDLE];
        $this->assertStringStartsWith('2 new payments at ', $news[Live::KEY_MESSAGE]);
        $this->assertStringEndsWith(': 1.24 USDC', $news[Live::KEY_MESSAGE]);
        $this->assertGreaterThan($latest, $news[Live::KEY_LATEST]);
    }

    /**
     * Test nobody else is told about payments.
     */
    public function testHeartbeatReceivedNeedsAdministrator(): void
    {
        $this->pay(10000, Testnet::BASE);
        wp_set_current_user(0);
        $this->assertSame(self::RESPONSE, $this->beat(0));
    }

    /**
     * Heartbeat data that isn't the payments page's.
     * @return array<string, array{array<string, mixed>}>
     */
    public static function dataProvider(): array
    {
        return [
            'another screen' => [[]],
            'not an array' => [[Live::HANDLE => '1']],
            'no network' => [[Live::HANDLE => [Live::KEY_LATEST => '0']]],
            'unknown network' => [[Live::HANDLE => [Live::KEY_LATEST => '0', Live::KEY_NETWORK => 'other']]],
            'no payment' => [[Live::HANDLE => [Live::KEY_NETWORK => Api::NETWORK_TESTNET]]],
            'not an ID' => [[Live::HANDLE => [Live::KEY_LATEST => ['0'], Live::KEY_NETWORK => Api::NETWORK_TESTNET]]],
        ];
    }

    /**
     * Test anything else in the heartbeat is left alone.
     * @param array<string, mixed> $data
     */
    #[DataProvider('dataProvider')]
    public function testHeartbeatReceivedIgnores(array $data): void
    {
        $this->pay(10000, Testnet::BASE);
        $this->assertSame(
            self::RESPONSE,
            $this->invoke($this->live, 'heartbeatReceived', self::RESPONSE, $data)
        );
    }

    /**
     * Test the script loads on the payments page only.
     */
    public function testEnqueueScripts(): void
    {
        $this->live->setPlugin($this->plugin);
        $this->invoke($this->live, 'enqueueScripts', 'index.php');
        $this->assertFalse(wp_script_is(Live::HANDLE));
        $this->invoke($this->live, 'enqueueScripts', Page::HOOK_SUFFIX);
        $this->assertTrue(wp_script_is(Live::HANDLE));
        $script = implode('', wp_scripts()->get_data(Live::HANDLE, 'before'));
        $this->assertStringContainsString(
            'window.wpX402Payments = {"handle":"wp-x402-payments","keyLatest":"latest","keyMessage":"message",' .
            '"keyNetwork":"network","sound":',
            $script,
            'The names the script shares with PHP.'
        );
        $this->assertStringContainsString('payment.mp3', $script);
        $this->assertFileExists($this->plugin->getPath('assets/audio/payment.mp3'));
    }

    /**
     * A heartbeat from the Testnet page. The browser sends numbers as text.
     * @param int $latest
     * @return array<string, mixed>
     */
    private function beat(int $latest): array
    {
        return $this->invoke($this->live, 'heartbeatReceived', self::RESPONSE, [
            Live::HANDLE => [Live::KEY_LATEST => (string)$latest, Live::KEY_NETWORK => Api::NETWORK_TESTNET],
        ]);
    }

    /**
     * Log a payment.
     * @param int $amount
     * @param Mainnet|Testnet $network
     */
    private function pay(int $amount, Mainnet|Testnet $network): void
    {
        $this->payments->add(new Payment(1, $amount, $network->value, '0xpayer', '0xhash', new DateTimeImmutable()));
    }
}
