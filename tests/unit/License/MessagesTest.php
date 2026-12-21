<?php

declare(strict_types=1);

namespace WpX402\WpX402\Tests\License;

use DateTimeImmutable;
use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\SettingsApiFactory;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use WpX402\WpX402\License\Answer;
use WpX402\WpX402\License\Client;
use WpX402\WpX402\License\Cron;
use WpX402\WpX402\License\License;
use WpX402\WpX402\License\Message;
use WpX402\WpX402\License\MessageNotices;
use WpX402\WpX402\License\Messages;
use WpX402\WpX402\License\PaidRequests;
use WpX402\WpX402\License\Status;
use WpX402\WpX402\Settings\Factory;
use WpX402\WpX402\Settings\Misc;
use WpX402\WpX402\Settings\Setting;
use WpX402\WpX402\Tests\TestCase;
use function array_map;
use function has_action;
use function json_decode;
use function ob_get_clean;
use function ob_start;
use function wp_set_current_user;
use function wp_styles;
use const JSON_THROW_ON_ERROR;

/**
 * Class MessagesTest
 * @package WpX402\WpX402\Tests\License
 */
#[CoversClass(Message::class)]
#[CoversClass(Messages::class)]
#[CoversClass(MessageNotices::class)]
#[UsesClass(Answer::class)]
#[UsesClass(Client::class)]
#[UsesClass(Cron::class)]
#[UsesClass(Factory::class)]
#[UsesClass(License::class)]
#[UsesClass(PaidRequests::class)]
#[UsesClass(Setting::class)]
class MessagesTest extends TestCase
{

    /**
     * Tear down.
     */
    public function tearDown(): void
    {
        Messages::clear();
        License::clear();
        wp_set_current_user(0);
        parent::tearDown();
    }

    /**
     * Test messages are read from the store's answer, keeping only https:// links and known levels.
     */
    public function testFromArray(): void
    {
        $message = Message::fromArray([
            Message::KEY_ID => 3,
            Message::KEY_TITLE => 'Heads up',
            Message::KEY_BODY => 'Maintenance on Sunday.',
            Message::KEY_LEVEL => 'loud',
            Message::KEY_URL => 'http://example.com/',
        ]);
        $this->assertSame(Message::LEVEL_INFO, $message?->level);
        $this->assertSame('', $message?->url);
        $this->assertNull(Message::fromArray([Message::KEY_ID => '3']));
        $this->assertTrue(new Message(1, 'a', 'b', expires: '2020-01-01T00:00:00+00:00')->isExpired());
        $this->assertFalse(new Message(1, 'a', 'b', expires: 'whenever')->isExpired());
    }

    /**
     * Test adding keeps the newest ID, drops dismissals of messages no longer kept, and hides dismissed and expired
     * messages.
     */
    public function testAddDismissAndShow(): void
    {
        $this->assertSame(0, Messages::getLastId());
        Messages::add([]);
        $this->assertSame(0, Messages::getLastId());

        Messages::add([new Message(1, 'One', 'First.'), new Message(2, 'Two', 'Second.', Message::LEVEL_WARNING)]);
        Messages::add([
            new Message(4, 'Four', 'Ended.', expires: '2027-01-01T00:00:00+00:00'),
            new Message(2, 'Two', 'Second.'),
        ]);
        $this->assertSame(4, Messages::getLastId());
        $now = new DateTimeImmutable('2027-06-01');
        $this->assertSame([2, 1], array_map(static fn(Message $message): int => $message->id, Messages::toShow($now)));

        $this->assertTrue(Messages::dismiss(1));
        $this->assertFalse(Messages::dismiss(99));
        $this->assertSame([2], array_map(static fn(Message $message): int => $message->id, Messages::toShow($now)));

        Messages::add([], [2]);
        $this->assertSame([], Messages::toShow($now));
        $this->assertSame(4, Messages::getLastId());
    }

    /**
     * Test the daily check always asks for newer messages and saves them, whatever the notices setting.
     */
    public function testCron(): void
    {
        $this->setLicenseStatus(Status::Valid);
        $this->fakeHttp([
            Answer::KEY_STATUS => Status::Valid->value,
            Answer::KEY_MESSAGES => [
                [Message::KEY_ID => 7, Message::KEY_TITLE => 'News', Message::KEY_BODY => 'A release.'],
                ['not' => 'a message'],
            ],
            Answer::KEY_MESSAGES_ENDED => [3, 'x'],
        ]);

        $this->invoke(new Cron(), 'check');
        $body = json_decode($this->requests[0]['args']['body'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(0, $body[Client::FIELD_MESSAGES_AFTER]);
        $this->assertSame(7, Messages::getLastId());

        $this->invoke(new Cron(), 'check');
        $body = json_decode($this->requests[1]['args']['body'], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(7, $body[Client::FIELD_MESSAGES_AFTER]);
    }

    /**
     * Test the notices show to administrators of sites that show messages, each with a named Dismiss button.
     */
    public function testRender(): void
    {
        $notices = new MessageNotices();
        $notices->setPlugin($this->plugin);
        $notices->addHooks();
        $this->assertNotFalse(has_action('admin_post_' . MessageNotices::ACTION));
        Messages::add([new Message(5, 'Heads up', 'Maintenance.', Message::LEVEL_WARNING, 'https://wp-x402.com/a/')]);
        wp_set_current_user(1);

        $this->assertSame('', $this->render($notices));

        $this->setMiscSettings([Misc::MESSAGES => 'on']);
        $html = $this->render($notices);
        $this->assertStringContainsString('notice-warning', $html);
        $this->assertStringContainsString('<strong>wp-x402 warning: Heads up</strong> Maintenance.', $html);
        $this->assertStringContainsString('Read more about Heads up', $html);
        $this->assertStringContainsString('aria-label="Dismiss &quot;Heads up&quot;"', $html);
        $this->assertStringContainsString('name="' . MessageNotices::ARG_ID . '" value="5"', $html);
        $this->assertStringContainsString('notice-warning ' . MessageNotices::CLASS_NAME . '"', $html);

        $this->invoke($notices, 'addInlineStyles');
        $inline = (array)wp_styles()->get_data(MessageNotices::STYLE_HANDLE, 'after');
        $this->assertContains(MessageNotices::STYLES, $inline);
        wp_styles()->add_data(MessageNotices::STYLE_HANDLE, 'after', []);

        // Nothing to show: no styles.
        Messages::dismiss(5);
        $this->invoke($notices, 'addInlineStyles');
        $this->assertNotContains(
            MessageNotices::STYLES,
            (array)wp_styles()->get_data(MessageNotices::STYLE_HANDLE, 'after')
        );

        wp_set_current_user(0);
        $this->assertSame('', $this->render($notices));
    }

    /**
     * Test this plugin's settings page always shows the current messages, dismissed ones too and with the notices
     * setting off, once, in the notice area by the Save button; another plugin's settings page doesn't.
     */
    public function testRenderOnSettings(): void
    {
        $notices = new MessageNotices();
        $notices->setPlugin($this->plugin);
        $notices->addHooks();
        $this->assertNotFalse(has_action(ActionHookName::SETTINGS_STICKY_ADMIN_NOTICE));
        wp_set_current_user(1);
        Messages::add([
            new Message(5, 'Heads up', 'Maintenance.', Message::LEVEL_WARNING),
            new Message(6, 'Over', 'Ended.', expires: '2020-01-01T00:00:00+00:00'),
        ]);
        Messages::dismiss(5);

        $ours = new WpSettingsApi(Factory::getPluginSettings($this->plugin));
        $html = $this->renderOnSettings($notices, $ours);
        $this->assertStringContainsString('<strong>wp-x402 warning: Heads up</strong> Maintenance.', $html);
        $this->assertStringContainsString('notice-warning inline', $html);
        $this->assertStringContainsString('aria-labelledby="wp-x402-messages-title"', $html);
        $this->assertStringNotContainsString('Over', $html);
        $this->assertStringNotContainsString('Dismiss', $html);

        $theirs = new WpSettingsApi(SettingsApiFactory::create([
            'domain' => 'another-plugin',
            'file' => __FILE__,
            'menu-slug' => 'another-plugin',
            'menu-title' => 'Another',
            'page-title' => 'Another',
            'prefix' => 'another_',
            'version' => '1.0.0',
        ]));
        $this->assertSame('', $this->renderOnSettings($notices, $theirs));

        Messages::add([new Message(7, 'News', 'A release.')]);
        $this->setMiscSettings([Misc::MESSAGES => 'on']);
        $_GET[MessageNotices::ARG_PAGE] = $this->plugin->getSlug();
        $this->assertSame('', $this->render($notices));
        unset($_GET[MessageNotices::ARG_PAGE]);
        $this->assertStringContainsString('News', $this->render($notices));
    }

    /**
     * Run renderOnSettings().
     * @param MessageNotices $notices
     * @param WpSettingsApi $wpSettingsApi
     * @return string
     */
    private function renderOnSettings(MessageNotices $notices, WpSettingsApi $wpSettingsApi): string
    {
        ob_start();
        $this->invoke($notices, 'renderOnSettings', $wpSettingsApi);

        return (string)ob_get_clean();
    }

    /**
     * Render the notices.
     * @param MessageNotices $notices
     * @return string
     */
    private function render(MessageNotices $notices): string
    {
        ob_start();
        $this->invoke($notices, 'render');

        return (string)ob_get_clean();
    }
}
